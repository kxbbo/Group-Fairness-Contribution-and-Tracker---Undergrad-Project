<?php

namespace App\Services;

use App\Models\EvidenceFile;
use App\Models\Meeting;
use App\Models\MeetingAttendance;
use App\Models\Milestone;
use App\Models\Task;
use App\Models\Team;
use App\Models\TimeLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ContributionAnalyticsService
{
    /**
     * @return array{members: array<int, array<string, mixed>>, averages: array<string, float>, member_count: int}
     */
    public function contributionReport(Team $team, ?Carbon $from, ?Carbon $to): array
    {
        $members = $this->members($team);
        $rows = [];
        foreach ($members as $member) {
            $rows[(int) $member->id] = [
                'id' => (int) $member->id,
                'name' => $member->name,
                'verified_weight' => 0.0,
                'task_share' => 0.0,
                'hours' => 0.0,
                'attendance_count' => 0,
                'attendance_rate' => 0.0,
                'evidence_count' => 0,
                'activity_count' => 0,
                'verified_task_count' => 0,
            ];
        }

        $tasks = Task::query()
            ->with(['contributionSplits', 'handovers'])
            ->where('team_id', $team->id)
            ->where('status', Task::STATUS_DONE)
            ->whereNotNull('verified_by')
            ->whereNotNull('verified_at')
            ->when($from, fn ($query) => $query->where('verified_at', '>=', $from->copy()->startOfDay()))
            ->when($to, fn ($query) => $query->where('verified_at', '<=', $to->copy()->endOfDay()))
            ->get();

        $totalVerifiedWeight = 0.0;
        foreach ($tasks as $task) {
            foreach ($task->memberWeightAllocation() as $memberId => $weight) {
                $memberId = (int) $memberId;
                if (!isset($rows[$memberId])) {
                    continue;
                }

                $allocatedWeight = (float) $weight;
                $rows[$memberId]['verified_weight'] += $allocatedWeight;
                $rows[$memberId]['verified_task_count']++;
                $rows[$memberId]['activity_count']++;
                $totalVerifiedWeight += $allocatedWeight;
            }
        }

        if ($totalVerifiedWeight > 0) {
            foreach ($rows as &$row) {
                $row['task_share'] = round(($row['verified_weight'] / $totalVerifiedWeight) * 100, 1);
            }
            unset($row);
        }

        $timeLogs = TimeLog::query()
            ->where('status', 'approved')
            ->whereHas('task', fn ($query) => $query->where('team_id', $team->id))
            ->when($from, fn ($query) => $query->where('start_time', '>=', $from->copy()->startOfDay()))
            ->when($to, fn ($query) => $query->where('start_time', '<=', $to->copy()->endOfDay()))
            ->get();

        foreach ($timeLogs as $timeLog) {
            $memberId = (int) $timeLog->user_id;
            if (!isset($rows[$memberId])) {
                continue;
            }

            $rows[$memberId]['hours'] += (int) $timeLog->duration_minutes / 60;
            $rows[$memberId]['activity_count']++;
        }

        $meetings = Meeting::query()
            ->where('team_id', $team->id)
            ->when($from, fn ($query) => $query->where('starts_at', '>=', $from->copy()->startOfDay()))
            ->when($to, fn ($query) => $query->where('starts_at', '<=', $to->copy()->endOfDay()))
            ->get(['id']);
        $meetingIds = $meetings->pluck('id');

        $attendanceCounts = array_fill_keys(array_keys($rows), 0);
        if ($meetingIds->isNotEmpty()) {
            $attendances = MeetingAttendance::query()
                ->whereIn('meeting_id', $meetingIds)
                ->whereIn('status', ['present', 'late'])
                ->get();

            foreach ($attendances as $attendance) {
                $memberId = (int) $attendance->user_id;
                if (!isset($rows[$memberId])) {
                    continue;
                }
                $attendanceCounts[$memberId]++;
                $rows[$memberId]['activity_count']++;
            }
        }

        $meetingCount = $meetings->count();
        foreach ($rows as $memberId => &$row) {
            $row['attendance_count'] = $attendanceCounts[$memberId];
            $row['attendance_rate'] = $meetingCount > 0
                ? round(($attendanceCounts[$memberId] / $meetingCount) * 100, 1)
                : 0.0;
        }
        unset($row);

        $evidenceFiles = EvidenceFile::query()
            ->whereHas('task', fn ($query) => $query->where('team_id', $team->id))
            ->when($from, fn ($query) => $query->where('created_at', '>=', $from->copy()->startOfDay()))
            ->when($to, fn ($query) => $query->where('created_at', '<=', $to->copy()->endOfDay()))
            ->get(['uploader_id']);

        foreach ($evidenceFiles as $file) {
            $memberId = (int) $file->uploader_id;
            if (!isset($rows[$memberId])) {
                continue;
            }
            $rows[$memberId]['evidence_count']++;
            $rows[$memberId]['activity_count']++;
        }

        foreach ($rows as &$row) {
            $row['verified_weight'] = round($row['verified_weight'], 2);
            $row['hours'] = round($row['hours'], 1);
        }
        unset($row);

        $averages = [];
        foreach (['task_share', 'hours', 'attendance_rate', 'activity_count'] as $metric) {
            $averages[$metric] = count($rows) > 0
                ? round(array_sum(array_column($rows, $metric)) / count($rows), 1)
                : 0.0;
        }

        return [
            'members' => array_values($rows),
            'averages' => $averages,
            'member_count' => count($rows),
            'meeting_count' => $meetingCount,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function rushReport(Team $team): array
    {
        $members = $this->members($team);
        $memberIds = $members->map(fn (User $member) => (int) $member->id)->all();
        $courseStart = $team->course?->created_at
            ? Carbon::parse($team->course->created_at)
            : null;

        $milestones = Milestone::query()
            ->where('course_id', $team->course_id)
            ->orderBy('deadline')
            ->get();

        $tasks = Task::query()
            ->with(['contributionSplits', 'handovers'])
            ->where('team_id', $team->id)
            ->where('status', Task::STATUS_DONE)
            ->whereNotNull('verified_by')
            ->whereNotNull('verified_at')
            ->get();

        $evidence = EvidenceFile::query()
            ->whereHas('task', fn ($query) => $query->where('team_id', $team->id))
            ->get(['uploader_id', 'created_at']);

        $timeLogs = TimeLog::query()
            ->where('status', 'approved')
            ->whereHas('task', fn ($query) => $query->where('team_id', $team->id))
            ->get(['user_id', 'start_time', 'duration_minutes']);

        $reports = [];
        $previousDeadline = null;
        foreach ($milestones as $milestone) {
            $deadline = Carbon::parse($milestone->deadline);
            $periodStart = $previousDeadline
                ? $previousDeadline->copy()
                : ($courseStart ? $courseStart->copy() : null);
            $previousDeadline = $deadline->copy();

            if (!$periodStart || $deadline->lessThanOrEqualTo($periodStart)) {
                $reports[] = [
                    'milestone' => $milestone,
                    'period_start' => $periodStart,
                    'deadline' => $deadline,
                    'rush_start' => null,
                    'members' => [],
                    'average_rush_share' => null,
                    'error' => 'The milestone interval has no valid start or ends before it begins.',
                ];
                continue;
            }

            $periodSeconds = $deadline->getTimestamp() - $periodStart->getTimestamp();
            $rushStart = $periodStart->copy()->addSeconds((int) ceil($periodSeconds * 0.8));
            $memberRows = [];
            foreach ($members as $member) {
                $memberRows[(int) $member->id] = [
                    'id' => (int) $member->id,
                    'name' => $member->name,
                    'total_weight' => 0.0,
                    'rush_weight' => 0.0,
                    'rush_share' => null,
                    'status' => 'no_data',
                    'evidence_count' => 0,
                    'rush_evidence_count' => 0,
                    'approved_hours' => 0.0,
                    'rush_hours' => 0.0,
                ];
            }

            foreach ($tasks as $task) {
                $verifiedAt = Carbon::parse($task->verified_at);
                if ($verifiedAt->lt($periodStart) || $verifiedAt->gt($deadline)) {
                    continue;
                }

                foreach ($task->memberWeightAllocation() as $memberId => $weight) {
                    $memberId = (int) $memberId;
                    if (!isset($memberRows[$memberId])) {
                        continue;
                    }
                    $memberRows[$memberId]['total_weight'] += (float) $weight;
                    if ($verifiedAt->greaterThanOrEqualTo($rushStart)) {
                        $memberRows[$memberId]['rush_weight'] += (float) $weight;
                    }
                }
            }

            foreach ($evidence as $file) {
                $createdAt = Carbon::parse($file->created_at);
                if ($createdAt->lt($periodStart) || $createdAt->gt($deadline)) {
                    continue;
                }
                $memberId = (int) $file->uploader_id;
                if (!isset($memberRows[$memberId])) {
                    continue;
                }
                $memberRows[$memberId]['evidence_count']++;
                if ($createdAt->greaterThanOrEqualTo($rushStart)) {
                    $memberRows[$memberId]['rush_evidence_count']++;
                }
            }

            foreach ($timeLogs as $timeLog) {
                $startedAt = Carbon::parse($timeLog->start_time);
                if ($startedAt->lt($periodStart) || $startedAt->gt($deadline)) {
                    continue;
                }
                $memberId = (int) $timeLog->user_id;
                if (!isset($memberRows[$memberId])) {
                    continue;
                }
                $hours = (int) $timeLog->duration_minutes / 60;
                $memberRows[$memberId]['approved_hours'] += $hours;
                if ($startedAt->greaterThanOrEqualTo($rushStart)) {
                    $memberRows[$memberId]['rush_hours'] += $hours;
                }
            }

            $classifiableShares = [];
            foreach ($memberRows as &$row) {
                $row['total_weight'] = round($row['total_weight'], 2);
                $row['rush_weight'] = round($row['rush_weight'], 2);
                $row['approved_hours'] = round($row['approved_hours'], 1);
                $row['rush_hours'] = round($row['rush_hours'], 1);
                if ($row['total_weight'] > 0) {
                    $row['rush_share'] = round(($row['rush_weight'] / $row['total_weight']) * 100, 1);
                    $row['status'] = $row['rush_share'] > 50 ? 'rushing' : 'steady';
                    $classifiableShares[] = $row['rush_share'];
                }
            }
            unset($row);

            $reports[] = [
                'milestone' => $milestone,
                'period_start' => $periodStart,
                'deadline' => $deadline,
                'rush_start' => $rushStart,
                'members' => array_values($memberRows),
                'average_rush_share' => count($classifiableShares) > 0
                    ? round(array_sum($classifiableShares) / count($classifiableShares), 1)
                    : null,
                'error' => null,
            ];
        }

        return $reports;
    }

    /**
     * @return Collection<int, User>
     */
    private function members(Team $team): Collection
    {
        $members = $team->members;
        if ($team->leader && !$members->contains('id', $team->leader->id)) {
            $members->push($team->leader);
        }

        return $members->unique('id')->values();
    }
}
