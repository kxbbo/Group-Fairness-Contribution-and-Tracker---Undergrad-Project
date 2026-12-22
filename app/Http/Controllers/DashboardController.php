<?php

namespace App\Http\Controllers;

use App\Models\EvidenceFile;
use App\Models\Milestone;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Services\WorkloadBalanceService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $teams = Team::with(['course', 'leader', 'members'])->get();

        return view('pulse.teams', compact('teams'));
    }

    public function show(int $teamId): View
    {
        $team = Team::with(['course', 'leader', 'members'])->findOrFail($teamId);

        $tasks = Task::with(['contributionSplits', 'handovers'])
            ->where('team_id', $teamId)->get();

        $names = [];
        $workload = [];

        $allMembers = $team->members ? clone $team->members : collect();

        if ($team->leader && !$allMembers->contains('id', $team->leader->id)) {
            $allMembers->push($team->leader);
        }

        foreach ($allMembers as $member) {
            $id = (int) $member->id;
            $names[$id] = $member->name;

            $workload[$id] = [
                'name' => $member->name,
                'tasks' => 0,
                'points' => 0.0,
                'share' => 0
            ];
        }

        $totalWeight = 0;
        $doneWeight = 0;
        $doneCount = 0;
        $overdueCount = 0;

        foreach ($tasks as $task) {
            $weight = (int) $task->difficulty_weight;
            $isDone = $task->isVerified();

            $totalWeight += $weight;

            if ($isDone) {
                $doneWeight += $weight;
                $doneCount++;
            } elseif ($task->status !== Task::STATUS_DONE && $task->due_date && $task->due_date->isPast()) {
                $overdueCount++;
            }

            foreach ($task->memberWeightAllocation() as $memberId => $allocatedPoints) {
                $memberId = (int) $memberId;

                if (isset($workload[$memberId])) {
                    $workload[$memberId]['tasks']++;

                    $workload[$memberId]['points'] = round(
                        $workload[$memberId]['points'] + (float) $allocatedPoints,
                        2
                    );
                }
            }
        }

        $progressPercent = $totalWeight > 0
            ? round(($doneWeight / $totalWeight) * 100, 1)
            : 0;

        foreach ($workload as $id => $row) {
            $workload[$id]['share'] = $totalWeight > 0
                ? round(($row['points'] / $totalWeight) * 100, 1)
                : 0;
        }

        $milestones = [];

        $allMilestones = Milestone::where('course_id', $team->course_id)
            ->orderBy('deadline')->get();

        foreach ($allMilestones as $m) {
            if (!$m->deadline || $m->deadline->isPast()) {
                continue;
            }

            $milestones[] = [
                'title' => $m->title,
                'date' => $m->deadline->format('d M Y'),
                'days_left' => (int) ceil(
                    ($m->deadline->getTimestamp() - time()) / 86400
                ),
            ];
        }

        $events = [];

        foreach ($tasks as $task) {
            if ($task->created_at) {
                $events[] = [
                    'time' => $task->created_at->getTimestamp(),
                    'type' => 'Task',
                    'text' => "Task created: {$task->title}",
                ];
            }

            if ($task->verified_at) {
                $who = $names[(int) $task->verified_by] ?? 'A teammate';

                $events[] = [
                    'time' => $task->verified_at->getTimestamp(),
                    'type' => 'Verified',
                    'text' => "{$who} verified \"{$task->title}\"",
                ];
            }

            $files = EvidenceFile::where('task_id', $task->id)->get();

            foreach ($files as $file) {
                if (!$file->created_at) {
                    continue;
                }

                $who = $names[(int) $file->uploader_id] ?? 'A teammate';

                $events[] = [
                    'time' => $file->created_at->getTimestamp(),
                    'type' => 'Evidence',
                    'text' => "{$who} uploaded {$file->file_name} (v{$file->version}) to \"{$task->title}\"",
                ];
            }
        }

        usort($events, function ($a, $b) {
            return $b['time'] <=> $a['time'];
        });

        $events = array_slice($events, 0, 20);

        $taskCount = $tasks->count();

        $activeUser = null;
        $activeUserId = session('active_user_id');

        if ($activeUserId) {
            $activeUser = User::find((int) $activeUserId);
        }

        if (!$activeUser && function_exists('auth')) {
            $activeUser = auth()->user();
        }

        $workloadService = new WorkloadBalanceService();

        $workloadReport = $workloadService->analyzeTeam($team, $tasks);

        $canViewWorkloadWarnings = $workloadService->canViewWarnings(
            $team,
            $activeUser
        );

        return view('pulse.show', compact(
            'team', 'taskCount', 'totalWeight', 'doneWeight',
            'doneCount', 'overdueCount', 'progressPercent',
            'workload', 'milestones', 'events',
            'workloadReport', 'canViewWorkloadWarnings'
        ));
    }
}
