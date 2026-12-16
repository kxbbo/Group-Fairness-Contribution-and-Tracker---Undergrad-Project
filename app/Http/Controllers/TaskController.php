<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Models\TaskVerification;
use App\Models\Team;
use App\Models\User;
use App\Services\WorkloadBalanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TaskController extends Controller
{
    /**
     * List all teams to select a task board.
     */
    public function teams(): View
    {
        $teams = Team::with(['course', 'leader', 'members', 'tasks'])->get();

        return view('tasks.teams', compact('teams'));
    }

    /**
     * Display the Kanban task board for a specific team.
     * Columns: To Do, In Progress, In Review, Done.
     */
    public function index(int $teamId): View
    {
        $team = Team::with(['course', 'leader', 'members'])->findOrFail($teamId);

        $tasks = Task::with(['assignee', 'verifier', 'evidenceFiles', 'contributionSplits.user', 'handovers.fromUser', 'handovers.toUser'])
            ->where('team_id', $teamId)
            ->orderBy('due_date')
            ->orderByDesc('difficulty_weight')
            ->get();

        $columns = [
            Task::STATUS_TO_DO => $tasks->where('status', Task::STATUS_TO_DO),
            Task::STATUS_IN_PROGRESS => $tasks->where('status', Task::STATUS_IN_PROGRESS),
            Task::STATUS_IN_REVIEW => $tasks->where('status', Task::STATUS_IN_REVIEW),
            Task::STATUS_DONE => $tasks->where('status', Task::STATUS_DONE),
        ];

        // Ensure an active simulated user is set in session for role-rule testing
        if (!session()->has('active_user_id')) {
            $defaultUser = $team->leader ?? $team->members->first() ?? User::first();
            if ($defaultUser) {
                session(['active_user_id' => $defaultUser->id, 'active_user_name' => $defaultUser->name]);
            }
        }

        $activeUserId = session('active_user_id');
        $activeUser = $activeUserId ? User::find($activeUserId) : null;

        // Team members for assignment and switching
        $members = $team->members;
        if ($team->leader && !$members->contains('id', $team->leader->id)) {
            $members->push($team->leader);
        }

        // Summary metrics (only peer-verified tasks count toward completed weight / fairness score)
        $totalWeight = $tasks->sum('difficulty_weight');
        $completedWeight = $tasks->filter(fn ($t) => $t->isVerified())->sum('difficulty_weight');
        $progressPercent = $totalWeight > 0 ? round(($completedWeight / $totalWeight) * 100, 1) : 0;

        // F8: Workload Balance Advisor (recalculated live on every board view after task changes)
        $workloadService = new WorkloadBalanceService();
        $workloadReport = $workloadService->analyzeTeam($team, $tasks);
        $canViewWorkloadWarnings = $workloadService->canViewWarnings($team, $activeUser);

        // F9: Disputed contribution splits visible to Team Leader & Instructor
        $disputedSplitTasks = $tasks->filter(fn ($t) => $t->hasDisputedSplit());

        return view('tasks.board', compact(
            'team',
            'columns',
            'tasks',
            'members',
            'activeUser',
            'totalWeight',
            'completedWeight',
            'progressPercent',
            'workloadReport',
            'canViewWorkloadWarnings',
            'disputedSplitTasks'
        ));
    }

    /**
     * Show form to create a new task for a team.
     */
    public function create(int $teamId): View
    {
        $team = Team::with(['members', 'leader'])->findOrFail($teamId);

        $members = $team->members;
        if ($team->leader && !$members->contains('id', $team->leader->id)) {
            $members->push($team->leader);
        }

        return view('tasks.create', compact('team', 'members'));
    }

    /**
     * Store a newly created task.
     */
    public function store(Request $request, int $teamId): RedirectResponse
    {
        $team = Team::with(['members', 'leader'])->findOrFail($teamId);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'difficulty_weight' => ['required', 'integer', 'between:1,5'],
            'assignee_id' => ['nullable', 'integer', 'exists:users,id'],
            'due_date' => ['nullable', 'date'],
        ]);

        $assigneeId = !empty($validated['assignee_id']) ? (int) $validated['assignee_id'] : null;
        if ($assigneeId !== null && !$this->isTeamMember($team, $assigneeId)) {
            return redirect()->route('tasks.create', $team->id)
                ->with('error', 'The selected assignee must belong to this team.');
        }

        $task = Task::create([
            'team_id' => $team->id,
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'difficulty_weight' => (int) $validated['difficulty_weight'],
            'assignee_id' => $assigneeId,
            'due_date' => $validated['due_date'] ?? null,
            'status' => Task::STATUS_TO_DO,
        ]);

        return redirect()->route('tasks.index', $team->id)
            ->with('success', "Task \"{$task->title}\" created successfully with difficulty weight {$task->difficulty_weight}.");
    }

    /**
     * Show form to edit an existing task.
     */
    public function edit(int $id): View
    {
        $task = Task::with('team.members', 'team.leader')->findOrFail($id);
        $team = $task->team;

        $members = $team->members;
        if ($team->leader && !$members->contains('id', $team->leader->id)) {
            $members->push($team->leader);
        }

        return view('tasks.edit', compact('task', 'team', 'members'));
    }

    /**
     * Update an existing task.
     */
    public function update(Request $request, int $id): RedirectResponse
    {
        $task = Task::with(['team.members', 'team.leader'])->findOrFail($id);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'difficulty_weight' => ['required', 'integer', 'between:1,5'],
            'assignee_id' => ['nullable', 'integer', 'exists:users,id'],
            'due_date' => ['nullable', 'date'],
        ]);

        // F10 Acceptance Rule: Reassignment of an already-assigned task is blocked without a handover record.
        $currentAssigneeId = !empty($task->assignee_id) ? (int) $task->assignee_id : null;
        $newAssigneeId = !empty($validated['assignee_id']) ? (int) $validated['assignee_id'] : null;
        if ($currentAssigneeId !== null && $newAssigneeId !== $currentAssigneeId) {
            return redirect()->route('tasks.edit', $task->id)
                ->with('error', 'Reassignment is blocked without a handover record. Use the Handover Credit Log (F10) so the previous owner can record percentage completed and a handover note.');
        }

        if ($newAssigneeId !== null && $task->team && !$this->isTeamMember($task->team, $newAssigneeId)) {
            return redirect()->route('tasks.edit', $task->id)
                ->with('error', 'The selected assignee must belong to this team.');
        }

        $task->update([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'difficulty_weight' => (int) $validated['difficulty_weight'],
            'assignee_id' => $newAssigneeId,
            'due_date' => $validated['due_date'] ?? null,
        ]);

        return redirect()->route('tasks.index', $task->team_id)
            ->with('success', "Task \"{$task->title}\" updated successfully.");
    }

    /**
     * Update task status enforcing SRS F6 transition rules:
     * - Only the assignee can start a task (To Do -> In Progress)
     * - Only a non-assignee can verify it (In Review -> Done)
     * - A member cannot move a task to Done directly (must go through In Review)
     */
    public function updateStatus(Request $request, int $id): RedirectResponse
    {
        $task = Task::with('assignee', 'team', 'evidenceFiles')->findOrFail($id);

        $request->validate([
            'status' => ['required', 'string', 'in:to_do,in_progress,in_review,done'],
            'return_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $targetStatus = $request->input('status');
        $activeUserId = session('active_user_id') ? (int) session('active_user_id') : null;

        // F7: A return reason is mandatory when returning from In Review to In Progress
        $returnReason = trim((string) $request->input('return_reason', ''));
        if ($targetStatus === Task::STATUS_IN_PROGRESS && $task->status === Task::STATUS_IN_REVIEW && $returnReason === '') {
            return redirect()->route('tasks.index', $task->team_id)
                ->with('error', 'A return reason is mandatory when returning a task for revisions.');
        }

        // Check rule enforcement
        $transitionCheck = $task->canTransitionTo($targetStatus, $activeUserId);
        if (!$transitionCheck['allowed']) {
            return redirect()->route('tasks.index', $task->team_id)
                ->with('error', $transitionCheck['message']);
        }

        $previousStatus = $task->status;
        $updates = ['status' => $targetStatus];

        // If moving to Done: recorded as verified by the active reviewer
        if ($targetStatus === Task::STATUS_DONE) {
            $updates['verified_by'] = $activeUserId;
            $updates['verified_at'] = date('Y-m-d H:i:s');
            $updates['return_reason'] = null;
        }

        // If returned to In Progress from In Review: capture mandatory reason
        if ($targetStatus === Task::STATUS_IN_PROGRESS && $previousStatus === Task::STATUS_IN_REVIEW) {
            $updates['return_reason'] = $returnReason;
            $updates['verified_by'] = null;
            $updates['verified_at'] = null;
        }

        // If reset to To Do: clear verifications
        if ($targetStatus === Task::STATUS_TO_DO) {
            $updates['verified_by'] = null;
            $updates['verified_at'] = null;
        }

        $task->update($updates);

        // F7: Record verification or return in task_verifications audit log
        if ($targetStatus === Task::STATUS_DONE && $activeUserId !== null) {
            $task->recordVerification($activeUserId, TaskVerification::ACTION_VERIFIED, 'Verified from Kanban task board.');
        } elseif ($targetStatus === Task::STATUS_IN_PROGRESS && $previousStatus === Task::STATUS_IN_REVIEW && $activeUserId !== null) {
            $task->recordVerification($activeUserId, TaskVerification::ACTION_RETURNED, $returnReason);
        }

        $statusLabel = Task::STATUSES[$targetStatus];
        return redirect()->route('tasks.index', $task->team_id)
            ->with('success', "Task status updated to \"{$statusLabel}\".");
    }

    /**
     * Delete a task.
     */
    public function destroy(int $id): RedirectResponse
    {
        $task = Task::findOrFail($id);
        $teamId = $task->team_id;
        $title = $task->title;

        $task->delete();

        return redirect()->route('tasks.index', $teamId)
            ->with('success', "Task \"{$title}\" deleted successfully.");
    }

    /**
     * Switch the active simulated user to test role-based rules.
     */
    public function switchUser(Request $request): RedirectResponse
    {
        $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $user = User::findOrFail($request->input('user_id'));
        session(['active_user_id' => $user->id, 'active_user_name' => $user->name]);

        return back()->with('info', "Active user switched to: {$user->name} ({$user->role}).");
    }

    private function isTeamMember(Team $team, int $userId): bool
    {
        if ($team->leader_id && (int) $team->leader_id === $userId) {
            return true;
        }
        if ($team->members && $team->members->contains('id', $userId)) {
            return true;
        }
        return false;
    }
}
