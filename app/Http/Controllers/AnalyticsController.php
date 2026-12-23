<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\ContributionAnalyticsService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class AnalyticsController extends Controller
{
    public function teams(): View
    {
        $user = $this->activeUser();
        $teams = Team::with(['course', 'leader', 'members'])
            ->orderBy('name')
            ->get()
            ->filter(fn (Team $team) => $this->canViewTeam($team, $user))
            ->values();

        return view('analytics.teams', compact('teams', 'user'));
    }

    public function show(Request $request, int $teamId, ContributionAnalyticsService $analytics): View
    {
        $team = Team::with(['course', 'leader', 'members'])->findOrFail($teamId);
        $user = $this->activeUser();
        abort_unless($this->canViewTeam($team, $user), 403);

        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $from = !empty($filters['from']) ? Carbon::parse($filters['from']) : null;
        $to = !empty($filters['to']) ? Carbon::parse($filters['to']) : null;

        $report = $analytics->contributionReport($team, $from, $to);
        $canViewAllMembers = $this->canViewAllMembers($user);
        $visibleMembers = $canViewAllMembers
            ? $report['members']
            : array_values(array_filter(
                $report['members'],
                fn (array $member) => (int) $member['id'] === (int) $user->id
            ));

        return view('analytics.show', compact(
            'team',
            'report',
            'visibleMembers',
            'canViewAllMembers',
            'from',
            'to'
        ));
    }

    public function rushTeams(): View
    {
        return view('rush.teams', ['teams' => $this->visibleTeams()]);
    }

    public function rushShow(int $teamId, ContributionAnalyticsService $analytics): View
    {
        $team = Team::with(['course', 'leader', 'members'])->findOrFail($teamId);
        $user = $this->activeUser();
        abort_unless($this->canViewTeam($team, $user), 403);

        $reports = $analytics->rushReport($team);
        $canViewAllMembers = $this->canViewAllMembers($user);
        if (!$canViewAllMembers) {
            foreach ($reports as &$report) {
                if ($report['members']) {
                    $report['members'] = array_values(array_filter(
                        $report['members'],
                        fn (array $member) => (int) $member['id'] === (int) $user->id
                    ));
                }
            }
            unset($report);
        }

        return view('rush.show', compact('team', 'reports', 'canViewAllMembers'));
    }

    private function visibleTeams(): Collection
    {
        $user = $this->activeUser();

        return Team::with(['course', 'leader', 'members'])
            ->orderBy('name')
            ->get()
            ->filter(fn (Team $team) => $this->canViewTeam($team, $user))
            ->values();
    }

    private function activeUser(): User
    {
        $activeUserId = session('active_user_id');
        $user = $activeUserId ? User::find((int) $activeUserId) : null;
        $user = $user ?? (function_exists('auth') ? auth()->user() : null);

        abort_unless($user instanceof User, 401);

        return $user;
    }

    private function canViewTeam(Team $team, User $user): bool
    {
        if ($user->role === 'admin') {
            return true;
        }

        if ($user->role === 'instructor') {
            return (int) ($team->course->instructor_id ?? 0) === (int) $user->id;
        }

        if ($team->leader && (int) $team->leader->id === (int) $user->id) {
            return true;
        }

        return TeamMember::query()
            ->where('team_id', $team->id)
            ->where('user_id', $user->id)
            ->whereNull('left_at')
            ->exists();
    }

    private function canViewAllMembers(User $user): bool
    {
        return in_array($user->role, ['instructor', 'admin'], true);
    }
}
