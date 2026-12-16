<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ContributionSplit;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * F9: Shared-Task Contribution Split
 * - Participants declare percentage shares on a joint task (must total 100%).
 * - A split counts only after all participants confirm.
 * - Mismatches / disputes are flagged for the Team Leader and Course Instructor.
 */
class ContributionSplitController extends Controller
{
    public const AUDIT_ACTION_DECLARED = 'contribution_split_declared';
    public const AUDIT_ACTION_DISPUTED = 'contribution_split_disputed';

    /**
     * List all teams and surface disputed splits for Team Leaders & Instructors.
     */
    public function teams(): View
    {
        $teams = Team::with(['course', 'leader', 'members', 'tasks.contributionSplits.user'])->get();
        $activeUser = $this->resolveActiveUser($teams->first());

        $teamSummaries = [];
        $disputedTasks = [];
        $disputedTaskIds = [];

        foreach ($teams as $team) {
            $jointCount = 0;
            $confirmedCount = 0;
            $pendingCount = 0;
            $disputedCount = 0;
            $canReview = $this->canReviewDisputes($team, $activeUser);

            foreach ($team->tasks as $task) {
                $status = $task->contributionSplitStatus();
                if ($status === 'none') {
                    continue;
                }
                $jointCount++;
                if ($status === ContributionSplit::STATUS_CONFIRMED) {
                    $confirmedCount++;
                } elseif ($status === ContributionSplit::STATUS_DISPUTED) {
                    $disputedCount++;
                    if ($canReview) {
                        $disputedTasks[] = [
                            'team' => $team,
                            'task' => $task,
                        ];
                        $disputedTaskIds[] = (int) $task->id;
                    }
                } else {
                    $pendingCount++;
                }
            }

            $teamSummaries[] = [
                'team' => $team,
                'joint_count' => $jointCount,
                'confirmed_count' => $confirmedCount,
                'pending_count' => $pendingCount,
                'disputed_count' => $disputedCount,
                'can_review_disputes' => $canReview,
            ];
        }

        $disputeNotes = $this->latestDisputeNotes($disputedTaskIds);

        return view('splits.teams', compact('teamSummaries', 'activeUser', 'disputedTasks', 'disputeNotes'));
    }

    /**
     * Display the Shared-Task Contribution Split workspace for a team.
     */
    public function index(int $teamId): View
    {
        $team = Team::with(['course', 'leader', 'members'])->findOrFail($teamId);
        $activeUser = $this->resolveActiveUser($team);
        $members = $this->teamMembers($team);

        $tasks = Task::with(['assignee', 'contributionSplits.user', 'contributionSplits.confirmer'])
            ->where('team_id', '=', $teamId)
            ->orderBy('due_date')
            ->orderByDesc('difficulty_weight')
            ->get();

        $jointTasks = $tasks->filter(fn ($t) => $t->hasContributionSplit());
        $confirmedTasks = $jointTasks->filter(fn ($t) => $t->isContributionSplitConfirmed());
        $disputedTasks = $jointTasks->filter(fn ($t) => $t->hasDisputedSplit());
        $pendingTasks = $jointTasks->filter(fn ($t) => $t->contributionSplitStatus() === ContributionSplit::STATUS_PENDING);

        $canReviewDisputes = $this->canReviewDisputes($team, $activeUser);
        $disputeNotes = $this->latestDisputeNotes(
            $disputedTasks->map(fn ($t) => (int) $t->id)->all()
        );

        $memberSplitCredit = [];
        foreach ($members as $member) {
            $memberSplitCredit[(int) $member->id] = [
                'member' => $member,
                'confirmed_points' => 0.0,
                'unconfirmed_points' => 0.0,
                'confirmed_count' => 0,
                'unconfirmed_count' => 0,
            ];
        }

        foreach ($jointTasks as $task) {
            $isConfirmed = $task->isContributionSplitConfirmed();
            foreach ($task->contributionSplits as $split) {
                $uid = (int) $split->user_id;
                if (!isset($memberSplitCredit[$uid])) {
                    continue;
                }
                $pts = round(((float) $task->difficulty_weight) * ((float) $split->declared_percent / 100.0), 2);
                if ($isConfirmed) {
                    $memberSplitCredit[$uid]['confirmed_points'] = round($memberSplitCredit[$uid]['confirmed_points'] + $pts, 2);
                    $memberSplitCredit[$uid]['confirmed_count']++;
                } else {
                    $memberSplitCredit[$uid]['unconfirmed_points'] = round($memberSplitCredit[$uid]['unconfirmed_points'] + $pts, 2);
                    $memberSplitCredit[$uid]['unconfirmed_count']++;
                }
            }
        }

        return view('splits.index', compact(
            'team',
            'activeUser',
            'members',
            'tasks',
            'jointTasks',
            'confirmedTasks',
            'pendingTasks',
            'disputedTasks',
            'canReviewDisputes',
            'disputeNotes',
            'memberSplitCredit'
        ));
    }

    /**
     * Declare or revise a percentage contribution split on a task.
     * Enforces: at least 2 team participants, valid percentages (> 0), total == 100%.
     */
    public function declareSplit(Request $request, int $id): RedirectResponse
    {
        $task = Task::with(['team.members', 'team.leader', 'team.course', 'contributionSplits'])->findOrFail($id);
        $team = $task->team;
        $activeUser = $this->resolveActiveUser($team);
        $members = $this->teamMembers($team);

        $memberIds = [];
        foreach ($members as $member) {
            $memberIds[(int) $member->id] = true;
        }

        if ($activeUser === null || (!isset($memberIds[(int) $activeUser->id]) && !$this->canReviewDisputes($team, $activeUser))) {
            return redirect()->route('splits.index', $team->id)
                ->with('error', 'Only a team member, team leader, or course instructor can declare a contribution split.');
        }

        $rawPercentages = $request->input('percentages', []);
        if (!is_array($rawPercentages)) {
            return redirect()->route('splits.index', $team->id)
                ->with('error', 'Invalid split submission.');
        }

        $entries = [];
        foreach ($rawPercentages as $uid => $val) {
            $trimmed = trim((string) $val);
            if ($trimmed === '') {
                continue;
            }
            if (!ctype_digit((string) $uid) || !isset($memberIds[(int) $uid])) {
                return redirect()->route('splits.index', $team->id)
                    ->with('error', 'All split participants must belong to this team.');
            }
            if (!is_numeric($trimmed)) {
                return redirect()->route('splits.index', $team->id)
                    ->with('error', 'Declared percentages must be valid numbers.');
            }
            $pct = round((float) $trimmed, 2);
            if ($pct <= 0.0 || $pct > 100.0) {
                return redirect()->route('splits.index', $team->id)
                    ->with('error', 'Each participant percentage must be greater than 0% and at most 100%.');
            }
            $entries[(int) $uid] = $pct;
        }

        if (count($entries) < 2) {
            return redirect()->route('splits.index', $team->id)
                ->with('error', 'A shared-task split requires at least 2 participating team members.');
        }

        $total = round(array_sum($entries), 2);
        if (abs($total - 100.0) > 0.01) {
            return redirect()->route('splits.index', $team->id)
                ->with('error', "Contribution split percentages must total 100% (currently {$total}%).");
        }

        $existingRows = ContributionSplit::where('task_id', '=', $task->id)->get();
        $existingByUser = [];
        foreach ($existingRows as $row) {
            $uid = (int) $row->user_id;
            if (!isset($entries[$uid])) {
                $row->delete();
            } else {
                $existingByUser[$uid] = $row;
            }
        }

        $now = date('Y-m-d H:i:s');
        $actorId = (int) $activeUser->id;

        foreach ($entries as $uid => $pct) {
            $isActor = $uid === $actorId;
            $payload = [
                'declared_percent' => $pct,
                'status' => $isActor ? ContributionSplit::STATUS_CONFIRMED : ContributionSplit::STATUS_PENDING,
                'confirmed_by' => $isActor ? $actorId : null,
                'confirmed_at' => $isActor ? $now : null,
            ];

            if (isset($existingByUser[$uid])) {
                $existingByUser[$uid]->update($payload);
            } else {
                ContributionSplit::create(array_merge([
                    'task_id' => $task->id,
                    'user_id' => $uid,
                ], $payload));
            }
        }

        try {
            AuditLog::create([
                'actor_id' => $actorId,
                'action' => self::AUDIT_ACTION_DECLARED,
                'entity_type' => 'Task',
                'entity_id' => $task->id,
                'old_values' => null,
                'new_values' => json_encode($entries),
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 255) : null,
            ]);
        } catch (\Throwable $e) {
            // Non-fatal if audit_logs insert fails
        }

        return redirect()->route('splits.index', $team->id)
            ->with('success', "Contribution split declared for \"{$task->title}\" (total: 100%). Waiting for all participants to confirm before it counts.");
    }

    /**
     * Confirm the active participant's share of a joint task split.
     */
    public function confirm(Request $request, int $id): RedirectResponse
    {
        $task = Task::with(['team', 'contributionSplits'])->findOrFail($id);
        $activeUser = $this->resolveActiveUser($task->team);

        if (!$task->hasContributionSplit() || abs($task->contributionSplitTotal() - 100.0) > 0.01) {
            return redirect()->route('splits.index', $task->team_id)
                ->with('error', 'This task does not have a valid 100% split to confirm.');
        }

        $participantRow = null;
        if ($activeUser !== null) {
            foreach ($task->contributionSplits as $split) {
                if ((int) $split->user_id === (int) $activeUser->id) {
                    $participantRow = $split;
                    break;
                }
            }
        }

        if ($participantRow === null) {
            return redirect()->route('splits.index', $task->team_id)
                ->with('error', 'Only a participant listed on this joint task can confirm their share of the split.');
        }

        $participantRow->update([
            'status' => ContributionSplit::STATUS_CONFIRMED,
            'confirmed_by' => (int) $activeUser->id,
            'confirmed_at' => date('Y-m-d H:i:s'),
        ]);

        $reloaded = Task::with('contributionSplits')->find($task->id);
        if ($reloaded && $reloaded->isContributionSplitConfirmed()) {
            return redirect()->route('splits.index', $task->team_id)
                ->with('success', "All participants confirmed the split for \"{$task->title}\". The contribution split now counts toward fairness and workload credit.");
        }

        return redirect()->route('splits.index', $task->team_id)
            ->with('success', "{$activeUser->name} confirmed their share on \"{$task->title}\". Waiting for remaining participants to confirm.");
    }

    /**
     * Flag a percentage mismatch / dispute on a joint task split.
     */
    public function dispute(Request $request, int $id): RedirectResponse
    {
        $task = Task::with(['team', 'contributionSplits'])->findOrFail($id);
        $activeUser = $this->resolveActiveUser($task->team);

        $participantRow = null;
        if ($activeUser !== null) {
            foreach ($task->contributionSplits as $split) {
                if ((int) $split->user_id === (int) $activeUser->id) {
                    $participantRow = $split;
                    break;
                }
            }
        }

        if ($participantRow === null) {
            return redirect()->route('splits.index', $task->team_id)
                ->with('error', 'Only a participant listed on this joint task can flag a mismatch.');
        }

        $reason = substr(trim((string) $request->input('reason', '')), 0, 500);
        if ($reason === '') {
            $reason = 'Participant flagged a percentage mismatch.';
        }

        $participantRow->update([
            'status' => ContributionSplit::STATUS_DISPUTED,
            'confirmed_by' => null,
            'confirmed_at' => null,
        ]);

        try {
            AuditLog::create([
                'actor_id' => (int) $activeUser->id,
                'action' => self::AUDIT_ACTION_DISPUTED,
                'entity_type' => 'Task',
                'entity_id' => $task->id,
                'old_values' => null,
                'new_values' => json_encode([
                    'user_id' => (int) $activeUser->id,
                    'user_name' => $activeUser->name,
                    'reason' => $reason,
                ]),
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 255) : null,
            ]);
        } catch (\Throwable $e) {
            // Non-fatal if audit_logs insert fails
        }

        return redirect()->route('splits.index', $task->team_id)
            ->with('success', "Mismatch flagged on \"{$task->title}\". Split credit is paused and visible to the team leader and instructor.");
    }

    /**
     * Collect active team members including the leader.
     */
    private function teamMembers(Team $team): Collection
    {
        $members = $team->members ? clone $team->members : collect();
        if ($team->leader && !$members->contains('id', $team->leader->id)) {
            $members->push($team->leader);
        }

        return $members;
    }

    /**
     * Only Team Leader, Course Instructor, or Admin can see flagged split disputes.
     */
    private function canReviewDisputes(Team $team, ?User $user): bool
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
     * Fetch the latest dispute note per task from audit_logs.
     *
     * @param array<int, int> $taskIds
     * @return array<int, array{user_name: string, reason: string, created_at: mixed}>
     */
    private function latestDisputeNotes(array $taskIds): array
    {
        if (empty($taskIds)) {
            return [];
        }

        $notes = [];
        try {
            $logs = AuditLog::where('action', '=', self::AUDIT_ACTION_DISPUTED)
                ->where('entity_type', '=', 'Task')
                ->whereIn('entity_id', array_values(array_unique($taskIds)))
                ->orderByDesc('id')
                ->get();

            foreach ($logs as $log) {
                $tid = (int) $log->entity_id;
                if (isset($notes[$tid])) {
                    continue;
                }
                $decoded = is_array($log->new_values)
                    ? $log->new_values
                    : json_decode((string) $log->new_values, true);

                if (is_array($decoded)) {
                    $notes[$tid] = [
                        'user_name' => (string) ($decoded['user_name'] ?? 'Participant'),
                        'reason' => (string) ($decoded['reason'] ?? 'Mismatch flagged.'),
                        'created_at' => $log->created_at,
                    ];
                }
            }
        } catch (\Throwable $e) {
            // Fall back to empty notes if audit_logs is unavailable
        }

        return $notes;
    }

    /**
     * Resolve the active simulated or authenticated user.
     */
    private function resolveActiveUser(?Team $team = null): ?User
    {
        if (!session()->has('active_user_id')) {
            $defaultUser = ($team ? ($team->leader ?? $team->members->first()) : null)
                ?? User::where('role', 'instructor')->first()
                ?? User::first();

            if ($defaultUser) {
                session(['active_user_id' => $defaultUser->id, 'active_user_name' => $defaultUser->name]);
            }
        }

        $activeUserId = session('active_user_id');
        if ($activeUserId) {
            $user = User::find((int) $activeUserId);
            if ($user) {
                return $user;
            }
        }

        return function_exists('auth') ? auth()->user() : null;
    }
}
