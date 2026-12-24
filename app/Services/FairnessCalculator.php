<?php

namespace App\Services;

use App\Models\Course;
use App\Models\EvidenceFile;
use App\Models\FairnessScore;
use App\Models\Meeting;
use App\Models\MeetingAttendance;
use App\Models\PeerRating;
use App\Models\PeerRound;
use App\Models\RatingFlag;
use App\Models\Task;
use App\Models\Team;
use App\Models\TimeLog;

/**
 * F18: Explainable Fairness Score Engine & What-If Simulator (Member 4)
 *
 * Computes normalized (0-100) contribution metrics per team member from:
 * - F1: Course formula_weights (dynamic or overridden cleanly for What-If simulation)
 * - F6/F7/F9/F10: Peer-verified Task difficulty weights (+ confirmed splits & handovers)
 * - F16/F17: Anonymous Peer Evaluations down-weighted by RatingFlag severity
 * - F12: Approved TimeLogs + bounded deductions for plausibility_flag entries
 * - F11: Valid non-altered EvidenceFile deliverables
 * - F13: Verified MeetingAttendance check-ins across team meetings
 */
class FairnessCalculator
{
    public const DEFAULT_WEIGHTS = [
        'tasks' => 30,
        'peer_rating' => 30,
        'hours' => 15,
        'evidence' => 15,
        'attendance' => 10,
    ];

    public const PLAUSIBILITY_PENALTY_PER_FLAG = 5.0;
    public const MAX_PLAUSIBILITY_PENALTY = 15.0;

    /**
     * Resolve 5 formula weights totaling 100 from an override array, course JSON, or defaults.
     *
     * @param array<string, float|int>|null $overrideWeights
     * @return array<string, float>
     */
    public function resolveWeights(?Course $course, ?array $overrideWeights = null): array
    {
        if (is_array($overrideWeights)) {
            $normalized = $this->sanitizeWeightArray($overrideWeights);
            if ($normalized !== null) {
                return $normalized;
            }
        }

        if ($course !== null) {
            $raw = $course->formula_weights;
            if (is_string($raw)) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $raw = $decoded;
                }
            }
            if (is_array($raw)) {
                $normalized = $this->sanitizeWeightArray($raw);
                if ($normalized !== null) {
                    return $normalized;
                }
            }
        }

        return [
            'tasks' => 30.0,
            'peer_rating' => 30.0,
            'hours' => 15.0,
            'evidence' => 15.0,
            'attendance' => 10.0,
        ];
    }

    /**
     * Compute explainable fairness scores for every active member of a team.
     *
     * @param array<string, float|int>|null $overrideWeights Optional What-If weights (no DB writes when $persist is false)
     * @return array<int, array<string, mixed>>
     */
    public function calculateForTeam(Team $team, bool $persist = true, ?array $overrideWeights = null): array
    {
        $team->loadMissing(['course', 'leader', 'members']);

        $members = [];
        $memberIds = [];
        if ($team->members) {
            foreach ($team->members as $member) {
                $uid = (int) $member->id;
                if (!isset($members[$uid])) {
                    $members[$uid] = $member;
                    $memberIds[] = $uid;
                }
            }
        }
        if ($team->leader && !isset($members[(int) $team->leader->id])) {
            $lid = (int) $team->leader->id;
            $members[$lid] = $team->leader;
            $memberIds[] = $lid;
        }

        if (empty($memberIds)) {
            return [];
        }

        $weights = $this->resolveWeights($team->course, $overrideWeights);

        // ------------------------------------------------------------------
        // 1. F6 / F7 / F9 / F10: Verified Task Weights + Splits + Handovers
        // ------------------------------------------------------------------
        $tasks = Task::with(['contributionSplits', 'handovers'])
            ->where('team_id', '=', (int) $team->id)
            ->get();

        $taskMap = [];
        $teamTaskIds = [];
        $verifiedWeights = array_fill_keys($memberIds, 0.0);
        $unverifiedWeights = array_fill_keys($memberIds, 0.0);
        $verifiedCounts = array_fill_keys($memberIds, 0);

        foreach ($tasks as $task) {
            $tid = (int) $task->id;
            $taskMap[$tid] = $task;
            $teamTaskIds[] = $tid;

            $allocations = $task->memberWeightAllocation();
            if ($task->isVerified()) {
                foreach ($allocations as $uid => $creditWeight) {
                    $uid = (int) $uid;
                    if (isset($verifiedWeights[$uid])) {
                        $verifiedWeights[$uid] = round($verifiedWeights[$uid] + (float) $creditWeight, 2);
                        $verifiedCounts[$uid]++;
                    }
                }
            } else {
                foreach ($allocations as $uid => $pendingWeight) {
                    $uid = (int) $uid;
                    if (isset($unverifiedWeights[$uid])) {
                        $unverifiedWeights[$uid] = round($unverifiedWeights[$uid] + (float) $pendingWeight, 2);
                    }
                }
            }
        }
        $taskScores = $this->normalizeRelativeScores($verifiedWeights);

        // ------------------------------------------------------------------
        // 2. F16 / F17: Anonymous Peer Evaluations + Flag Down-Weighting
        // ------------------------------------------------------------------
        $rounds = $team->course_id
            ? PeerRound::where('course_id', '=', (int) $team->course_id)->get()
            : collect([]);
        $roundIds = $rounds->pluck('id')->all();

        $peerScores = array_fill_keys($memberIds, 0.0);
        $rawPeerScores = array_fill_keys($memberIds, 0.0);
        $adjustedPeerMean5 = array_fill_keys($memberIds, 0.0);
        $rawPeerMean5 = array_fill_keys($memberIds, 0.0);
        $ratingsReceivedCounts = array_fill_keys($memberIds, 0);
        $flaggedRatingsCounts = array_fill_keys($memberIds, 0);
        $appliedMultipliersMeta = array_fill_keys($memberIds, []);

        if (!empty($roundIds)) {
            $allRatings = PeerRating::whereIn('round_id', $roundIds)->get();
            $allFlags = RatingFlag::whereIn('round_id', $roundIds)->get();

            $flagsByRoundRater = [];
            foreach ($allFlags as $flag) {
                $key = ((int) $flag->round_id) . ':' . ((int) $flag->rater_id);
                $flagsByRoundRater[$key][] = $flag;
            }

            $weightedNumerators = array_fill_keys($memberIds, 0.0);
            $weightedDenominators = array_fill_keys($memberIds, 0.0);
            $rawSums = array_fill_keys($memberIds, 0.0);

            foreach ($allRatings as $rating) {
                $raterId = (int) $rating->rater_id;
                $rateeId = (int) $rating->ratee_id;
                if ($raterId === $rateeId || !isset($members[$rateeId])) {
                    continue;
                }

                $entryMean = (
                    (int) $rating->effort
                    + (int) $rating->reliability
                    + (int) $rating->communication
                    + (int) $rating->quality
                ) / 4.0;

                $flagKey = ((int) $rating->round_id) . ':' . $raterId;
                $raterFlags = $flagsByRoundRater[$flagKey] ?? [];
                $multiplier = RatingFlag::combinedMultiplier($raterFlags);

                $rawSums[$rateeId] += $entryMean;
                $ratingsReceivedCounts[$rateeId]++;
                $weightedNumerators[$rateeId] += ($entryMean * $multiplier);
                $weightedDenominators[$rateeId] += $multiplier;

                if (!empty($raterFlags)) {
                    $flaggedRatingsCounts[$rateeId]++;
                    $appliedMultipliersMeta[$rateeId][] = $multiplier;
                }
            }

            foreach ($memberIds as $uid) {
                if ($ratingsReceivedCounts[$uid] > 0) {
                    $rawMean = $rawSums[$uid] / $ratingsReceivedCounts[$uid];
                    $rawPeerMean5[$uid] = round($rawMean, 2);
                    $rawPeerScores[$uid] = round(min(100.0, ($rawMean / 5.0) * 100.0), 2);
                }
                if ($weightedDenominators[$uid] > 0.0) {
                    $adjMean = $weightedNumerators[$uid] / $weightedDenominators[$uid];
                    $adjustedPeerMean5[$uid] = round($adjMean, 2);
                    $peerScores[$uid] = round(min(100.0, ($adjMean / 5.0) * 100.0), 2);
                }
            }
        }

        // ------------------------------------------------------------------
        // 3. F12: Approved TimeLogs + Plausibility Deductions
        // ------------------------------------------------------------------
        $timeLogs = TimeLog::whereIn('user_id', $memberIds)->get();
        $teamTaskIdLookup = array_flip($teamTaskIds);
        $approvedMinutes = array_fill_keys($memberIds, 0.0);
        $plausibilityFlagCounts = array_fill_keys($memberIds, 0);

        foreach ($timeLogs as $log) {
            $uid = (int) $log->user_id;
            if (!isset($members[$uid])) {
                continue;
            }
            if ($log->task_id !== null && !isset($teamTaskIdLookup[(int) $log->task_id])) {
                continue;
            }

            if ((string) $log->status === 'approved') {
                $approvedMinutes[$uid] += max(0.0, (float) $log->duration_minutes);
            }
            if ((bool) $log->plausibility_flag) {
                $plausibilityFlagCounts[$uid]++;
            }
        }
        $hoursScores = $this->normalizeRelativeScores($approvedMinutes);

        $plausibilityDeductions = [];
        foreach ($memberIds as $uid) {
            $plausibilityDeductions[$uid] = min(
                self::MAX_PLAUSIBILITY_PENALTY,
                round($plausibilityFlagCounts[$uid] * self::PLAUSIBILITY_PENALTY_PER_FLAG, 2)
            );
        }

        // ------------------------------------------------------------------
        // 4. F11: Valid (Non-Altered) Evidence Vault Deliverables
        // ------------------------------------------------------------------
        $validEvidenceCounts = array_fill_keys($memberIds, 0.0);
        $alteredEvidenceCounts = array_fill_keys($memberIds, 0);

        if (!empty($teamTaskIds)) {
            $evidenceFiles = EvidenceFile::whereIn('task_id', $teamTaskIds)->get();
            foreach ($evidenceFiles as $file) {
                $task = $taskMap[(int) $file->task_id] ?? null;
                $creditUid = (int) ($file->uploader_id ?: ($task->assignee_id ?? 0));
                if (!isset($members[$creditUid])) {
                    continue;
                }

                if ($this->isEvidenceTampered($file)) {
                    $alteredEvidenceCounts[$creditUid]++;
                } else {
                    $validEvidenceCounts[$creditUid] += 1.0;
                }
            }
        }
        $evidenceScores = $this->normalizeRelativeScores($validEvidenceCounts);

        // ------------------------------------------------------------------
        // 5. F13: Meeting Attendance Score
        // ------------------------------------------------------------------
        $meetings = Meeting::where('team_id', '=', (int) $team->id)->get();
        $totalMeetings = $meetings->count();
        $meetingIds = $meetings->pluck('id')->all();

        $attendedPoints = array_fill_keys($memberIds, 0.0);
        $attendanceRecordCounts = array_fill_keys($memberIds, 0);
        if ($totalMeetings > 0 && !empty($meetingIds)) {
            $attendances = MeetingAttendance::whereIn('meeting_id', $meetingIds)->get();
            $seenMemberMeetings = [];
            foreach ($attendances as $att) {
                $uid = (int) $att->user_id;
                $mid = (int) $att->meeting_id;
                if (!isset($members[$uid]) || isset($seenMemberMeetings[$uid][$mid])) {
                    continue;
                }
                $seenMemberMeetings[$uid][$mid] = true;

                $status = strtolower((string) ($att->status ?? 'present'));
                if ($status === 'present') {
                    $attendedPoints[$uid] += 1.0;
                    $attendanceRecordCounts[$uid]++;
                } elseif ($status === 'late') {
                    $attendedPoints[$uid] += 0.5;
                    $attendanceRecordCounts[$uid]++;
                }
            }
        }

        $attendanceScores = [];
        foreach ($memberIds as $uid) {
            $attendanceScores[$uid] = $totalMeetings > 0
                ? round(min(100.0, ($attendedPoints[$uid] / $totalMeetings) * 100.0), 2)
                : 0.0;
        }

        // ------------------------------------------------------------------
        // 6. Weighted Sum, Plausibility Deduction & Persistence
        // ------------------------------------------------------------------
        if ($persist) {
            FairnessScore::where('team_id', '=', (int) $team->id)->delete();
        }

        $nowStr = date('Y-m-d H:i:s');
        $results = [];

        foreach ($memberIds as $uid) {
            $tScore = $taskScores[$uid];
            $pScore = $peerScores[$uid];
            $hScore = $hoursScores[$uid];
            $eScore = $evidenceScores[$uid];
            $aScore = $attendanceScores[$uid];
            $deduction = $plausibilityDeductions[$uid];

            $wTasks = round($tScore * ($weights['tasks'] / 100.0), 2);
            $wPeer = round($pScore * ($weights['peer_rating'] / 100.0), 2);
            $wHours = round($hScore * ($weights['hours'] / 100.0), 2);
            $wEvidence = round($eScore * ($weights['evidence'] / 100.0), 2);
            $wAttendance = round($aScore * ($weights['attendance'] / 100.0), 2);

            $gross = round($wTasks + $wPeer + $wHours + $wEvidence + $wAttendance, 2);
            $total = round(max(0.0, min(100.0, $gross - $deduction)), 2);

            $breakdown = [
                'weights' => $weights,
                'weighted_contributions' => [
                    'tasks' => $wTasks,
                    'peer_rating' => $wPeer,
                    'hours' => $wHours,
                    'evidence' => $wEvidence,
                    'attendance' => $wAttendance,
                ],
                'normalized_scores' => [
                    'tasks' => $tScore,
                    'peer_rating' => $pScore,
                    'hours' => $hScore,
                    'evidence' => $eScore,
                    'attendance' => $aScore,
                ],
                'raw_metrics' => [
                    'verified_task_weight' => $verifiedWeights[$uid],
                    'unverified_task_weight' => $unverifiedWeights[$uid],
                    'verified_tasks_count' => $verifiedCounts[$uid],
                    'raw_peer_mean_5' => $rawPeerMean5[$uid],
                    'adjusted_peer_mean_5' => $adjustedPeerMean5[$uid],
                    'raw_peer_score_100' => $rawPeerScores[$uid],
                    'ratings_received_count' => $ratingsReceivedCounts[$uid],
                    'flagged_ratings_count' => $flaggedRatingsCounts[$uid],
                    'downweight_multipliers' => $appliedMultipliersMeta[$uid],
                    'approved_minutes' => (int) round($approvedMinutes[$uid]),
                    'approved_hours' => round($approvedMinutes[$uid] / 60.0, 2),
                    'plausibility_flagged_logs' => $plausibilityFlagCounts[$uid],
                    'valid_evidence_count' => (int) $validEvidenceCounts[$uid],
                    'altered_evidence_count' => $alteredEvidenceCounts[$uid],
                    'meetings_attended' => $attendanceRecordCounts[$uid],
                    'total_meetings' => $totalMeetings,
                ],
                'summary' => [
                    'gross_score' => $gross,
                    'plausibility_deduction' => $deduction,
                    'total_fairness_score' => $total,
                    'fair_share_benchmark_pct' => round(100.0 / max(1, count($memberIds)), 1),
                    'is_simulation' => !$persist || $overrideWeights !== null,
                ],
            ];

            $savedRecord = null;
            if ($persist) {
                $savedRecord = FairnessScore::create([
                    'user_id' => $uid,
                    'team_id' => (int) $team->id,
                    'task_score' => $tScore,
                    'peer_score' => $pScore,
                    'hours_score' => $hScore,
                    'evidence_score' => $eScore,
                    'attendance_score' => $aScore,
                    'plausibility_deduction' => $deduction,
                    'components_breakdown' => $breakdown,
                    'total_fairness_score' => $total,
                    'computed_at' => $nowStr,
                ]);
            }

            $results[] = [
                'user' => $members[$uid],
                'user_id' => $uid,
                'team_id' => (int) $team->id,
                'task_score' => $tScore,
                'peer_score' => $pScore,
                'hours_score' => $hScore,
                'evidence_score' => $eScore,
                'attendance_score' => $aScore,
                'plausibility_deduction' => $deduction,
                'total_fairness_score' => $total,
                'components_breakdown' => $breakdown,
                'computed_at' => $nowStr,
                'record' => $savedRecord,
            ];
        }

        usort($results, function (array $a, array $b): int {
            return $b['total_fairness_score'] <=> $a['total_fairness_score'];
        });

        return $results;
    }

    /**
     * Recalculate stored fairness scores across all teams in a course.
     */
    public function calculateForCourse(int $courseId, bool $persist = true): int
    {
        $teams = Team::with(['course', 'leader', 'members'])
            ->where('course_id', '=', $courseId)
            ->get();

        $updatedTeams = 0;
        foreach ($teams as $team) {
            $this->calculateForTeam($team, $persist);
            $updatedTeams++;
        }

        return $updatedTeams;
    }

    /**
     * Normalize non-negative member raw totals onto a 0-100 scale cleanly:
     * benchmark = (equal_share + max_member_value) / 2.
     * Ensures equal balanced teams earn 100.0 while preserving hero vs low differentiation.
     *
     * @param array<int, float> $valuesByMember
     * @return array<int, float>
     */
    private function normalizeRelativeScores(array $valuesByMember): array
    {
        if (empty($valuesByMember)) {
            return [];
        }

        $total = array_sum($valuesByMember);
        if ($total <= 0.0) {
            return array_fill_keys(array_keys($valuesByMember), 0.0);
        }

        $count = count($valuesByMember);
        $equalShare = $total / $count;
        $maxVal = max($valuesByMember);
        $benchmark = max(0.0001, ($equalShare + $maxVal) / 2.0);

        $scores = [];
        foreach ($valuesByMember as $uid => $val) {
            $scores[$uid] = round(min(100.0, max(0.0, ($val / $benchmark) * 100.0)), 2);
        }

        return $scores;
    }

    /**
     * Determine whether an EvidenceFile is altered/tampered without falsely rejecting
     * seeded demo records whose physical paths don't exist in local storage.
     */
    private function isEvidenceTampered(EvidenceFile $file): bool
    {
        if ((bool) $file->is_altered) {
            return true;
        }

        if (empty($file->sha256_hash)) {
            return true;
        }

        $fullPath = EvidenceFile::getUploadPath($file->file_path);
        if ($fullPath !== null && is_file($fullPath)) {
            $currentHash = hash_file('sha256', $fullPath);
            return $currentHash === false || !hash_equals((string) $file->sha256_hash, $currentHash);
        }

        return false;
    }

    /**
     * Validate and sanitize a 5-weight map summing to 100.
     *
     * @param array<string, mixed> $input
     * @return array<string, float>|null
     */
    private function sanitizeWeightArray(array $input): ?array
    {
        $weights = [];
        $sum = 0.0;
        foreach (array_keys(self::DEFAULT_WEIGHTS) as $key) {
            if (!isset($input[$key]) || !is_numeric($input[$key])) {
                return null;
            }
            $val = (float) $input[$key];
            if ($val < 0.0 || $val > 100.0) {
                return null;
            }
            $weights[$key] = round($val, 2);
            $sum += $val;
        }

        if (abs($sum - 100.0) > 0.05) {
            return null;
        }

        return $weights;
    }
}
