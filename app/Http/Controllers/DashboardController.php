<?php

namespace App\Http\Controllers;

use App\Models\EvidenceFile;
use App\Models\Milestone;
use App\Models\Task;
use App\Models\Team;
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
        $tasks = Task::where('team_id', $teamId)->get();

        $names = [];
        $workload = [];

        foreach ($team->members as $member) {
            $id = (int) $member->id;
            $names[$id] = $member->name;

            $workload[$id] = [
                'name' => $member->name,
                'tasks' => 0,
                'points' => 0,
                'share' => 0
            ];
        }

        $totalWeight = 0;
        $doneWeight = 0;
        $doneCount = 0;
        $overdueCount = 0;

        foreach ($tasks as $task) {
            $weight = (int) $task->difficulty_weight;
            $isDone = $task->status === Task::STATUS_DONE;

            $totalWeight += $weight;

            if ($isDone) {
                $doneWeight += $weight;
                $doneCount++;
            } elseif ($task->due_date && $task->due_date->isPast()) {
                $overdueCount++;
            }

            $assigneeId = (int) $task->assignee_id;

            if (isset($workload[$assigneeId])) {
                $workload[$assigneeId]['tasks']++;
                $workload[$assigneeId]['points'] += $weight;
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

        return view('pulse.show', compact(
            'team', 'taskCount', 'totalWeight', 'doneWeight',
            'doneCount', 'overdueCount', 'progressPercent',
            'workload', 'milestones', 'events'
        ));
    }
}
