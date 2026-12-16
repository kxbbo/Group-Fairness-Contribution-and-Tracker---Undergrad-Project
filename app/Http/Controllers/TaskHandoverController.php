<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Task;
use App\Models\TaskHandover;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * F10: Handover Credit Log
 * - Reassignment of an assigned task requires the previous owner to record
 *   the percentage completed and a handover note.
 * - Credit is divided between members in the fairness score (weight × recorded %).
 * - Recorded handover history is visible and immutable (cannot be edited or deleted).
 */
class TaskHandoverController extends Controller
{
    public const AUDIT_ACTION_HANDED_OVER = 'task_handed_over';

    /**
     * List all teams to open their Handover Credit Log workspace.
     */
    public function teams(): View
    {
        $teams = Team::with(['course', 'leader', 'members', 'tasks.handovers'])->get();
        $activeUser = $this->resolveActiveUser($teams->first());

        $teamSummaries = [];
        foreach ($teams as $team) {
            $handoverCount = 0;
            $handedOverTasksCount = 0;
            $reassignableCount = 0;

            foreach ($team->tasks as $task) {
                $count = $task->handovers->count();
                $handoverCount += $count;
                if ($count > 0) {
                    $handedOverTasksCount++;
                }
                if (!empty($task->assignee_id) && $task->status !== Task::STATUS_DONE) {
                    $reassignableCount++;
                }
            }

            $teamSummaries[] = [
                'team' => $team,
                'handover_count' => $handoverCount,
                'handed_over_tasks_count' => $handedOverTasksCount,
                'reassignable_count' => $reassignableCount,
            ];
        }

        return view('handovers.teams', compact('teamSummaries', 'activeUser'));
    }

    /**
     * Display the Handover Credit Log workspace, credit allocation, and immutable history for a team.
     */
    public function index(int $teamId): View
    {
        $team = Team::with(['course', 'leader', 'members'])->findOrFail($teamId);
        $activeUser = $this->resolveActiveUser($team);
        $members = $this->teamMembers($team);

        $tasks = Task::with(['assignee', 'handovers.fromUser', 'handovers.toUser', 'contributionSplits'])
            ->where('team_id', '=', $teamId)
            ->orderBy('due_date')
            ->orderByDesc('difficulty_weight')
            ->get();

        $reassignableTasks = $tasks->filter(
            fn ($t) => !empty($t->assignee_id) && $t->status !== Task::STATUS_DONE
        );
        $handedOverTasks = $tasks->filter(fn ($t) => $t->hasHandovers());

        $handoverHistory = [];
        foreach ($tasks as $task) {
            foreach ($task->handovers as $handover) {
                $handoverHistory[] = [
                    'handover' => $handover,
                    'task' => $task,
                    'from_user' => $handover->fromUser,
                    'to_user' => $handover->toUser,
                    'credited_weight' => round(((float) $task->difficulty_weight) * ((float) $handover->percent_done / 100.0), 2),
                ];
            }
        }

        usort($handoverHistory, function ($a, $b) {
            $cA = $a['handover']->created_at;
            $cB = $b['handover']->created_at;
            $tA = $cA ? strtotime(is_object($cA) ? $cA->format('Y-m-d H:i:s') : (string) $cA) : 0;
            $tB = $cB ? strtotime(is_object($cB) ? $cB->format('Y-m-d H:i:s') : (string) $cB) : 0;
            if ($tB !== $tA) {
                return $tB <=> $tA;
            }
            return (int) $b['handover']->id <=> (int) $a['handover']->id;
        });

        $memberHandoverCredit = [];
        foreach ($members as $member) {
            $memberHandoverCredit[(int) $member->id] = [
                'member' => $member,
                'verified_credit' => 0.0,
                'pending_credit' => 0.0,
                'total_credit' => 0.0,
                'handed_over_tasks_count' => 0,
            ];
        }

        foreach ($handedOverTasks as $task) {
            $isVerified = $task->isVerified();
            $pctAllocation = $task->handoverPercentageAllocation();
            foreach ($pctAllocation as $uid => $pct) {
                $uid = (int) $uid;
                if (!isset($memberHandoverCredit[$uid]) || $pct <= 0.0) {
                    continue;
                }
                $pts = round(((float) $task->difficulty_weight) * ($pct / 100.0), 2);
                $memberHandoverCredit[$uid]['total_credit'] = round($memberHandoverCredit[$uid]['total_credit'] + $pts, 2);
                $memberHandoverCredit[$uid]['handed_over_tasks_count']++;
                if ($isVerified) {
                    $memberHandoverCredit[$uid]['verified_credit'] = round($memberHandoverCredit[$uid]['verified_credit'] + $pts, 2);
                } else {
                    $memberHandoverCredit[$uid]['pending_credit'] = round($memberHandoverCredit[$uid]['pending_credit'] + $pts, 2);
                }
            }
        }

        return view('handovers.index', compact(
            'team',
            'activeUser',
            'members',
            'tasks',
            'reassignableTasks',
            'handedOverTasks',
            'handoverHistory',
            'memberHandoverCredit'
        ));
    }

    /**
     * Record an immutable handover log entry and reassign the task to the new owner.
     */
    public function store(Request $request, int $id): RedirectResponse
    {
        $task = Task::with(['team.members', 'team.leader', 'assignee', 'handovers'])->findOrFail($id);
        $team = $task->team;
        $activeUser = $this->resolveActiveUser($team);
        $members = $this->teamMembers($team);

        if (empty($task->assignee_id)) {
            return redirect()->route('handovers.index', $team->id)
                ->with('error', 'Unassigned tasks do not have a previous owner to hand over. Assign an initial owner on the task edit page.');
        }

        if ($task->status === Task::STATUS_DONE) {
            return redirect()->route('handovers.index', $team->id)
                ->with('error', 'Verified/completed tasks cannot be reassigned.');
        }

        $currentOwnerId = (int) $task->assignee_id;
        $currentOwnerName = $task->assignee->name ?? ('User #' . $currentOwnerId);

        if ($activeUser === null || (int) $activeUser->id !== $currentOwnerId) {
            return redirect()->route('handovers.index', $team->id)
                ->with('error', "Only the current task owner ({$currentOwnerName}) can record a handover and reassign this task. Switch Actor in the navbar to {$currentOwnerName}.");
        }

        $toUserRaw = trim((string) $request->input('to_user_id', ''));
        if ($toUserRaw === '' || !ctype_digit($toUserRaw)) {
            return redirect()->route('handovers.index', $team->id)
                ->with('error', 'Please select a teammate to reassign this task to.');
        }

        $toUserId = (int) $toUserRaw;
        $membersById = [];
        foreach ($members as $member) {
            $membersById[(int) $member->id] = $member;
        }

        if (!isset($membersById[$toUserId])) {
            return redirect()->route('handovers.index', $team->id)
                ->with('error', 'The selected new owner must belong to this team.');
        }

        if ($toUserId === $currentOwnerId) {
            return redirect()->route('handovers.index', $team->id)
                ->with('error', 'You must reassign the task to a different teammate.');
        }

        $percentRaw = trim((string) $request->input('percent_done', ''));
        if ($percentRaw === '' || !is_numeric($percentRaw)) {
            return redirect()->route('handovers.index', $team->id)
                ->with('error', 'Please enter a valid completion percentage (0 to 100).');
        }

        $percentDone = round((float) $percentRaw, 2);
        $remaining = $task->remainingHandoverPercent();
        if ($percentDone < 0.0 || $percentDone > $remaining + 1e-9) {
            return redirect()->route('handovers.index', $team->id)
                ->with('error', "Recorded percentage completed must be between 0% and {$remaining}% (remaining uncredited share).");
        }

        $handoverNote = trim((string) $request->input('handover_note', ''));
        if ($handoverNote === '') {
            return redirect()->route('handovers.index', $team->id)
                ->with('error', 'A handover note is required before reassigning a task.');
        }

        if (strlen($handoverNote) > 2000) {
            return redirect()->route('handovers.index', $team->id)
                ->with('error', 'Handover note cannot exceed 2000 characters.');
        }

        $now = date('Y-m-d H:i:s');
        TaskHandover::create([
            'task_id' => $task->id,
            'from_user_id' => $currentOwnerId,
            'to_user_id' => $toUserId,
            'percent_done' => $percentDone,
            'handover_note' => $handoverNote,
            'created_at' => $now,
        ]);

        $task->update([
            'assignee_id' => $toUserId,
        ]);

        $newOwner = $membersById[$toUserId];
        $fromCredit = round(((float) $task->difficulty_weight) * ($percentDone / 100.0), 2);
        $remainingAfter = round(max(0.0, $remaining - $percentDone), 2);
        $toCredit = round(((float) $task->difficulty_weight) * ($remainingAfter / 100.0), 2);

        try {
            AuditLog::create([
                'actor_id' => $currentOwnerId,
                'action' => self::AUDIT_ACTION_HANDED_OVER,
                'entity_type' => 'Task',
                'entity_id' => $task->id,
                'old_values' => json_encode(['assignee_id' => $currentOwnerId]),
                'new_values' => json_encode([
                    'from_user_id' => $currentOwnerId,
                    'to_user_id' => $toUserId,
                    'percent_done' => $percentDone,
                    'handover_note' => $handoverNote,
                ]),
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 255) : null,
            ]);
        } catch (\Throwable $e) {
            // Non-fatal if audit_logs insert fails
        }

        return redirect()->route('handovers.index', $team->id)
            ->with('success', "Task \"{$task->title}\" handed over from {$currentOwnerName} ({$percentDone}% = {$fromCredit} pts) to {$newOwner->name} ({$remainingAfter}% remaining = {$toCredit} pts).");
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
