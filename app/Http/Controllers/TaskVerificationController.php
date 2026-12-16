<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Models\TaskVerification;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * F7: Peer-Verified Completion
 * - Teammates review attached evidence for tasks marked ready (In Review).
 * - Either verifies the task (Done) or returns it with a mandatory reason.
 * - Enforces: assignee cannot verify own task, evidence is required, return reason is mandatory.
 * - Only verified tasks count toward the fairness score.
 */
class TaskVerificationController extends Controller
{
    /**
     * List all teams to select a Peer Verification Queue.
     */
    public function teams(): View
    {
        $teams = Team::with(['course', 'leader', 'members', 'tasks'])->get();

        return view('verifications.teams', compact('teams'));
    }

    /**
     * Display the F7 Peer Verification Queue, Evidence Review, and Fairness Score Impact for a team.
     */
    public function index(int $teamId): View
    {
        $team = Team::with(['course', 'leader', 'members'])->findOrFail($teamId);

        // Ensure an active simulated user is set in session for role-rule testing
        if (!session()->has('active_user_id')) {
            $defaultUser = $team->leader ?? $team->members->first() ?? User::first();
            if ($defaultUser) {
                session(['active_user_id' => $defaultUser->id, 'active_user_name' => $defaultUser->name]);
            }
        }

        $activeUserId = session('active_user_id');
        $activeUser = $activeUserId ? User::find($activeUserId) : null;

        $tasks = Task::with(['assignee', 'verifier', 'evidenceFiles', 'verifications', 'contributionSplits', 'handovers'])
            ->where('team_id', $teamId)
            ->orderBy('due_date')
            ->orderByDesc('difficulty_weight')
            ->get();

        $reviewTasks = $tasks->where('status', Task::STATUS_IN_REVIEW);
        $verifiedTasks = $tasks->filter(fn ($t) => $t->isVerified());

        $totalWeight = $tasks->sum('difficulty_weight');

        $members = $team->members;
        if ($team->leader && !$members->contains('id', $team->leader->id)) {
            $members->push($team->leader);
        }

        // Compute fairness score contribution per member: ONLY verified tasks count (with F9 confirmed splits & F10 handovers)
        $verifiedPointsByMember = [];
        $pendingPointsByMember = [];
        $verifiedCountByMember = [];
        foreach ($members as $member) {
            $mid = (int) $member->id;
            $verifiedPointsByMember[$mid] = 0.0;
            $pendingPointsByMember[$mid] = 0.0;
            $verifiedCountByMember[$mid] = 0;
        }

        foreach ($tasks as $task) {
            $allocation = $task->memberWeightAllocation();
            $isVerified = $task->isVerified();
            foreach ($allocation as $uid => $allocatedWeight) {
                $uid = (int) $uid;
                if (!isset($verifiedPointsByMember[$uid])) {
                    continue;
                }
                if ($isVerified) {
                    $verifiedPointsByMember[$uid] += (float) $allocatedWeight;
                    $verifiedCountByMember[$uid]++;
                } else {
                    $pendingPointsByMember[$uid] += (float) $allocatedWeight;
                }
            }
        }

        $verifiedWeight = round(array_sum($verifiedPointsByMember), 2);
        $unverifiedWeight = round(max(0.0, (float) $totalWeight - $verifiedWeight), 2);

        $memberFairness = [];
        foreach ($members as $member) {
            $mid = (int) $member->id;
            $verifiedPoints = round($verifiedPointsByMember[$mid], 2);
            $pendingPoints = round($pendingPointsByMember[$mid], 2);
            $fairnessShare = $verifiedWeight > 0 ? round(($verifiedPoints / $verifiedWeight) * 100, 1) : 0;

            $memberFairness[] = [
                'member' => $member,
                'verified_points' => $verifiedPoints,
                'pending_points' => $pendingPoints,
                'verified_count' => $verifiedCountByMember[$mid],
                'fairness_share' => $fairnessShare,
            ];
        }

        // Collect verification audit history for this team's tasks
        $auditHistory = [];
        $usersById = [];
        foreach (User::all() as $u) {
            $usersById[(int) $u->id] = $u;
        }
        foreach ($tasks as $t) {
            foreach ($t->verifications as $v) {
                $auditHistory[] = [
                    'verification' => $v,
                    'task' => $t,
                    'verifier' => $usersById[(int) $v->verifier_id] ?? null,
                ];
            }
        }
        usort($auditHistory, function ($a, $b) {
            $cA = $a['verification']->created_at;
            $cB = $b['verification']->created_at;
            $tA = $cA ? strtotime(is_object($cA) ? $cA->format('Y-m-d H:i:s') : (string) $cA) : 0;
            $tB = $cB ? strtotime(is_object($cB) ? $cB->format('Y-m-d H:i:s') : (string) $cB) : 0;
            return $tB <=> $tA;
        });

        return view('verifications.index', compact(
            'team',
            'tasks',
            'reviewTasks',
            'verifiedTasks',
            'members',
            'activeUser',
            'totalWeight',
            'verifiedWeight',
            'unverifiedWeight',
            'memberFairness',
            'auditHistory'
        ));
    }

    /**
     * Verify a task in 'In Review' and mark it 'Done'.
     * Enforces: non-assignee reviewer only, and task must have attached evidence.
     */
    public function verify(Request $request, int $id): RedirectResponse
    {
        $task = Task::with(['assignee', 'team', 'evidenceFiles'])->findOrFail($id);

        $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $activeUserId = session('active_user_id') ? (int) session('active_user_id') : null;
        $transitionCheck = $task->canTransitionTo(Task::STATUS_DONE, $activeUserId);

        if (!$transitionCheck['allowed']) {
            return redirect()->route('verifications.index', $task->team_id)
                ->with('error', $transitionCheck['message']);
        }

        $notes = trim((string) $request->input('notes', ''));

        $task->update([
            'status' => Task::STATUS_DONE,
            'verified_by' => $activeUserId,
            'verified_at' => date('Y-m-d H:i:s'),
            'return_reason' => null,
        ]);

        $task->recordVerification(
            $activeUserId,
            TaskVerification::ACTION_VERIFIED,
            $notes !== '' ? $notes : 'Evidence reviewed and task verified.'
        );

        return redirect()->route('verifications.index', $task->team_id)
            ->with('success', "Task \"{$task->title}\" verified and marked Done. Its {$task->difficulty_weight} weight points now count toward the fairness score.");
    }

    /**
     * Return a task from 'In Review' back to 'In Progress' with a mandatory reason.
     */
    public function returnTask(Request $request, int $id): RedirectResponse
    {
        $task = Task::with(['assignee', 'team'])->findOrFail($id);

        $reason = trim((string) $request->input('return_reason', ''));
        if ($reason === '') {
            return redirect()->route('verifications.index', $task->team_id)
                ->with('error', 'A return reason is mandatory when returning a task for revisions.');
        }

        $request->validate([
            'return_reason' => ['required', 'string', 'max:1000'],
        ]);

        if ($task->status !== Task::STATUS_IN_REVIEW) {
            return redirect()->route('verifications.index', $task->team_id)
                ->with('error', 'Only tasks currently in "In Review" can be returned for revisions.');
        }

        $activeUserId = session('active_user_id') ? (int) session('active_user_id') : null;
        $transitionCheck = $task->canTransitionTo(Task::STATUS_IN_PROGRESS, $activeUserId);

        if (!$transitionCheck['allowed']) {
            return redirect()->route('verifications.index', $task->team_id)
                ->with('error', $transitionCheck['message']);
        }

        $task->update([
            'status' => Task::STATUS_IN_PROGRESS,
            'return_reason' => $reason,
            'verified_by' => null,
            'verified_at' => null,
        ]);

        $task->recordVerification(
            $activeUserId,
            TaskVerification::ACTION_RETURNED,
            $reason
        );

        return redirect()->route('verifications.index', $task->team_id)
            ->with('success', "Task \"{$task->title}\" returned to In Progress with revision notes.");
    }
}
