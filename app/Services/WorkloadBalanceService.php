<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;

/**
 * F8: Workload Balance Advisor
 *
 * Calculates each team member's share of total task difficulty weight, compares it
 * against the equal share baseline (100 / member_count), and flags members who
 * deviate by more than the configurable thresholds as "Carrying the team" (Hero)
 * or "Low contribution" (Free-rider risk).
 */
class WorkloadBalanceService
{
    public const DEFAULT_HERO_THRESHOLD = 15;
    public const DEFAULT_LOW_THRESHOLD = 15;
    public const MIN_THRESHOLD = 1;
    public const MAX_THRESHOLD = 50;

    public const FLAG_HERO = 'hero';
    public const FLAG_LOW = 'low_contribution';
    public const FLAG_BALANCED = 'balanced';

    public const AUDIT_ACTION_THRESHOLDS = 'workload_thresholds_updated';

    /**
     * Load configured thresholds for a team (AuditLog -> session fallback -> defaults).
     *
     * @return array{hero_threshold: int, low_threshold: int}
     */
    public function getThresholds(int $teamId): array
    {
        try {
            $entry = AuditLog::where('action', '=', self::AUDIT_ACTION_THRESHOLDS)
                ->where('entity_type', '=', 'Team')
                ->where('entity_id', '=', $teamId)
                ->orderByDesc('id')
                ->first();

            if ($entry && $entry->new_values) {
                $decoded = is_array($entry->new_values)
                    ? $entry->new_values
                    : json_decode((string) $entry->new_values, true);

                if (
                    is_array($decoded)
                    && isset($decoded['hero_threshold'], $decoded['low_threshold'])
                    && $this->isValidThreshold($decoded['hero_threshold'])
                    && $this->isValidThreshold($decoded['low_threshold'])
                ) {
                    return [
                        'hero_threshold' => (int) $decoded['hero_threshold'],
                        'low_threshold' => (int) $decoded['low_threshold'],
                    ];
                }
            }
        } catch (\Throwable $e) {
            // Fall through to session/default thresholds if audit_logs query fails
        }

        $sessionThresholds = session("f8_thresholds_team_{$teamId}");
        if (
            is_array($sessionThresholds)
            && isset($sessionThresholds['hero_threshold'], $sessionThresholds['low_threshold'])
            && $this->isValidThreshold($sessionThresholds['hero_threshold'])
            && $this->isValidThreshold($sessionThresholds['low_threshold'])
        ) {
            return [
                'hero_threshold' => (int) $sessionThresholds['hero_threshold'],
                'low_threshold' => (int) $sessionThresholds['low_threshold'],
            ];
        }

        return [
            'hero_threshold' => self::DEFAULT_HERO_THRESHOLD,
            'low_threshold' => self::DEFAULT_LOW_THRESHOLD,
        ];
    }

    /**
     * Persist updated hero/low-contribution deviation thresholds for a team.
     *
     * @return array{hero_threshold: int, low_threshold: int}
     */
    public function updateThresholds(int $teamId, int $heroThreshold, int $lowThreshold, ?int $actorId = null): array
    {
        $heroThreshold = max(self::MIN_THRESHOLD, min(self::MAX_THRESHOLD, $heroThreshold));
        $lowThreshold = max(self::MIN_THRESHOLD, min(self::MAX_THRESHOLD, $lowThreshold));

        $old = $this->getThresholds($teamId);
        $new = [
            'hero_threshold' => $heroThreshold,
            'low_threshold' => $lowThreshold,
        ];

        session(["f8_thresholds_team_{$teamId}" => $new]);

        try {
            AuditLog::create([
                'actor_id' => $actorId,
                'action' => self::AUDIT_ACTION_THRESHOLDS,
                'entity_type' => 'Team',
                'entity_id' => $teamId,
                'old_values' => json_encode($old),
                'new_values' => json_encode($new),
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 255) : null,
            ]);
        } catch (\Throwable $e) {
            // Session already persists thresholds if audit_logs is unavailable
        }

        return $new;
    }

    /**
     * Only the Team Leader and Course Instructor (or Admin) may view imbalance warnings
     * and configure thresholds.
     */
    public function canViewWarnings(Team $team, ?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        if (in_array($user->role ?? '', ['instructor', 'admin'], true)) {
            return true;
        }

        if ($team->leader_id && (int) $user->id === (int) $team->leader_id) {
            return true;
        }

        if ($team->course && $team->course->instructor_id && (int) $user->id === (int) $team->course->instructor_id) {
            return true;
        }

        return false;
    }

    /**
     * Analyze workload balance across all members of a team.
     *
     * @param iterable<int, Task>|null $tasks
     * @param array{hero_threshold: int, low_threshold: int}|null $thresholds
     * @return array<string, mixed>
     */
    public function analyzeTeam(Team $team, $tasks = null, ?array $thresholds = null): array
    {
        $membersById = [];
        if ($team->members) {
            foreach ($team->members as $member) {
                $membersById[(int) $member->id] = $member;
            }
        }
        if ($team->leader && !isset($membersById[(int) $team->leader->id])) {
            $membersById[(int) $team->leader->id] = $team->leader;
        }

        if ($tasks === null) {
            $tasks = Task::with(['contributionSplits', 'handovers'])->where('team_id', '=', (int) $team->id)->get();
        }

        if ($thresholds === null) {
            $thresholds = $this->getThresholds((int) $team->id);
        }

        $memberCount = count($membersById);
        $totalWeight = 0.0;
        $unassignedWeight = 0.0;

        $countsByMember = [];
        $pointsByMember = [];
        foreach ($membersById as $memberId => $member) {
            $countsByMember[$memberId] = 0;
            $pointsByMember[$memberId] = 0.0;
        }

        foreach ($tasks as $task) {
            $weight = (float) $task->difficulty_weight;
            $totalWeight += $weight;

            $allocation = $task->memberWeightAllocation();
            if (empty($allocation)) {
                $unassignedWeight += $weight;
                continue;
            }

            foreach ($allocation as $memberId => $allocatedWeight) {
                $memberId = (int) $memberId;
                if (isset($membersById[$memberId])) {
                    $countsByMember[$memberId]++;
                    $pointsByMember[$memberId] += (float) $allocatedWeight;
                } else {
                    $unassignedWeight += (float) $allocatedWeight;
                }
            }
        }

        $equalShareRaw = $memberCount > 0 ? (100.0 / $memberCount) : 0.0;
        $equalShare = round($equalShareRaw, 1);
        $heroThreshold = (int) $thresholds['hero_threshold'];
        $lowThreshold = (int) $thresholds['low_threshold'];
        $heroCutoff = round(min(100.0, $equalShareRaw + $heroThreshold), 1);
        $lowCutoff = round(max(0.0, $equalShareRaw - $lowThreshold), 1);

        $memberRows = [];
        $heroMembers = [];
        $lowMembers = [];
        $flaggedMembers = [];

        foreach ($membersById as $memberId => $member) {
            $points = round($pointsByMember[$memberId], 2);
            $shareRaw = $totalWeight > 0 ? ($points / $totalWeight) * 100.0 : 0.0;
            $share = round($shareRaw, 1);
            $deviationRaw = $totalWeight > 0 ? ($shareRaw - $equalShareRaw) : 0.0;
            $deviation = round($deviationRaw, 1);

            $flag = self::FLAG_BALANCED;
            $label = 'Balanced';
            $riskType = null;

            if ($totalWeight > 0 && $memberCount > 0) {
                if ($deviationRaw > $heroThreshold + 1e-9) {
                    $flag = self::FLAG_HERO;
                    $label = 'Carrying the team';
                    $riskType = 'Hero';
                } elseif ($deviationRaw < -$lowThreshold - 1e-9) {
                    $flag = self::FLAG_LOW;
                    $label = 'Low contribution';
                    $riskType = 'Free-rider risk';
                }
            }

            $row = [
                'user' => $member,
                'id' => $memberId,
                'name' => $member->name,
                'is_leader' => $team->leader_id && (int) $team->leader_id === $memberId,
                'tasks_count' => $countsByMember[$memberId],
                'points' => $points,
                'share' => $share,
                'deviation' => $deviation,
                'flag' => $flag,
                'label' => $label,
                'risk_type' => $riskType,
            ];

            $memberRows[$memberId] = $row;
            if ($flag === self::FLAG_HERO) {
                $heroMembers[$memberId] = $row;
                $flaggedMembers[$memberId] = $row;
            } elseif ($flag === self::FLAG_LOW) {
                $lowMembers[$memberId] = $row;
                $flaggedMembers[$memberId] = $row;
            }
        }

        return [
            'member_count' => $memberCount,
            'total_weight' => round($totalWeight, 2),
            'unassigned_weight' => round($unassignedWeight, 2),
            'equal_share' => $equalShare,
            'hero_threshold' => $heroThreshold,
            'low_threshold' => $lowThreshold,
            'hero_cutoff' => $heroCutoff,
            'low_cutoff' => $lowCutoff,
            'has_imbalance' => !empty($flaggedMembers),
            'members' => $memberRows,
            'hero_members' => $heroMembers,
            'low_members' => $lowMembers,
            'flagged_members' => $flaggedMembers,
        ];
    }

    private function isValidThreshold($value): bool
    {
        return is_numeric($value) && (int) $value >= self::MIN_THRESHOLD && (int) $value <= self::MAX_THRESHOLD;
    }
}
