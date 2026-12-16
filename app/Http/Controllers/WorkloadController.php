<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Services\WorkloadBalanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * F8: Workload Balance Advisor
 * - Computes each member's share of total task difficulty weight.
 * - Flags "Carrying the team" (hero) and "Low contribution" (free-rider risk)
 *   when deviation from equal share exceeds configurable thresholds.
 * - Warnings and threshold configuration are restricted to Team Leader and Instructor.
 */
class WorkloadController extends Controller
{
    /**
     * List all teams to open their Workload Balance Advisor.
     */
    public function teams(): View
    {
        $teams = Team::with(['course', 'leader', 'members', 'tasks.contributionSplits', 'tasks.handovers'])->get();
        $activeUser = $this->resolveActiveUser($teams->first());

        $service = new WorkloadBalanceService();
        $teamSummaries = [];
        foreach ($teams as $team) {
            $teamSummaries[] = [
                'team' => $team,
                'report' => $service->analyzeTeam($team, $team->tasks),
                'can_view_warnings' => $service->canViewWarnings($team, $activeUser),
            ];
        }

        return view('workload.teams', compact('teamSummaries', 'activeUser'));
    }

    /**
     * Display the Workload Balance Advisor for a specific team.
     */
    public function index(int $teamId): View
    {
        $team = Team::with(['course', 'leader', 'members'])->findOrFail($teamId);
        $activeUser = $this->resolveActiveUser($team);
        $tasks = Task::with(['contributionSplits', 'handovers'])->where('team_id', '=', $teamId)->get();

        $service = new WorkloadBalanceService();
        $report = $service->analyzeTeam($team, $tasks);
        $canViewWarnings = $service->canViewWarnings($team, $activeUser);

        return view('workload.index', compact('team', 'activeUser', 'report', 'canViewWarnings'));
    }

    /**
     * Update configurable hero and low-contribution deviation thresholds for a team.
     */
    public function updateThresholds(Request $request, int $teamId): RedirectResponse
    {
        $team = Team::with(['course', 'leader'])->findOrFail($teamId);
        $activeUser = $this->resolveActiveUser($team);
        $service = new WorkloadBalanceService();

        if (!$service->canViewWarnings($team, $activeUser)) {
            return redirect()->route('workload.index', $team->id)
                ->with('error', 'Only the team leader or course instructor can configure workload balance thresholds.');
        }

        $heroRaw = trim((string) $request->input('hero_threshold', ''));
        $lowRaw = trim((string) $request->input('low_threshold', ''));

        if (!ctype_digit($heroRaw) || !ctype_digit($lowRaw)) {
            return redirect()->route('workload.index', $team->id)
                ->with('error', 'Thresholds must be whole numbers between 1 and 50.');
        }

        $heroThreshold = (int) $heroRaw;
        $lowThreshold = (int) $lowRaw;

        if (
            $heroThreshold < WorkloadBalanceService::MIN_THRESHOLD
            || $heroThreshold > WorkloadBalanceService::MAX_THRESHOLD
            || $lowThreshold < WorkloadBalanceService::MIN_THRESHOLD
            || $lowThreshold > WorkloadBalanceService::MAX_THRESHOLD
        ) {
            return redirect()->route('workload.index', $team->id)
                ->with('error', 'Thresholds must be between 1% and 50%.');
        }

        $service->updateThresholds(
            $team->id,
            $heroThreshold,
            $lowThreshold,
            $activeUser ? (int) $activeUser->id : null
        );

        return redirect()->route('workload.index', $team->id)
            ->with('success', "Workload thresholds updated (Hero: > +{$heroThreshold}%, Low contribution: > -{$lowThreshold}% from equal share).");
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
