<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\TeamService;
use Closure;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * F2: Team Formation and Management (Member 1)
 *
 * Controller = receive the request, check the form, call TeamService, show a page.
 * The rules (team full, team locked, one team per course ...) are in App\Services\TeamService.
 */
class TeamController extends Controller
{
    public function __construct(private TeamService $teams)
    {
    }

    /** List all teams + the "join with invite code" box. */
    public function index(): View
    {
        $actor        = $this->actor();
        $isInstructor = $this->isInstructor($actor);

        $teams = Team::with(['course', 'leader'])
            ->withCount(['memberRecords as active_members_count' => fn ($q) => $q->whereNull('left_at')])
            ->orderBy('course_id')
            ->orderBy('name')
            ->get();

        $myTeamIds = TeamMember::where('user_id', $actor->id)->whereNull('left_at')->pluck('team_id')->all();

        return view('teams.index', compact('teams', 'actor', 'isInstructor', 'myTeamIds'));
    }

    public function create(): View
    {
        abort_unless($this->isInstructor($this->actor()), 403, 'Only an instructor can create teams.');

        $courses = Course::orderBy('code')->get();

        return view('teams.create', compact('courses'));
    }

    public function store(Request $request): RedirectResponse
    {
        $actor = $this->actor();

        if (!$this->isInstructor($actor)) {
            return redirect()->route('teams.index')->with('error', 'Only an instructor can create teams.');
        }

        $validated = $request->validate([
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'name'      => [
                'required', 'string', 'max:255',
                Rule::unique('teams', 'name')->where('course_id', $request->input('course_id')),
            ],
        ]);

        $team = $this->teams->createTeam(Course::findOrFail($validated['course_id']), trim($validated['name']), $actor);

        return redirect()->route('teams.show', $team->id)
            ->with('success', "Team {$team->name} created. Invite code: {$team->invite_code}");
    }

    /** One team: members, leader, lock status, invite code and membership history. */
    public function show(int $teamId): View
    {
        $actor        = $this->actor();
        $isInstructor = $this->isInstructor($actor);

        $team = Team::with(['course', 'leader'])->findOrFail($teamId);

        $activeRecords = TeamMember::with('user')
            ->where('team_id', $team->id)
            ->whereNull('left_at')
            ->orderBy('joined_at')
            ->get();

        // everybody who was ever in this team, with ALL the teams they have been in
        $userIds = TeamMember::where('team_id', $team->id)->pluck('user_id')->unique();
        $history = TeamMember::with(['user', 'team'])
            ->whereIn('user_id', $userIds)
            ->orderBy('user_id')
            ->orderBy('joined_at')
            ->get();

        // students who are not yet in any team of this course (for "assign")
        $busyIds = TeamMember::whereNull('left_at')
            ->whereHas('team', fn ($q) => $q->where('course_id', $team->course_id))
            ->pluck('user_id');
        $assignable = User::where('role', 'student')->whereNotIn('id', $busyIds)->orderBy('name')->get();

        $otherTeams = Team::where('course_id', $team->course_id)->where('id', '!=', $team->id)->orderBy('name')->get();

        $isMember    = $activeRecords->contains('user_id', $actor->id);
        $canSeeCode  = $isInstructor || $isMember;
        $locked      = $team->isLocked();
        $max         = (int) $team->course->team_size_max;
        $min         = (int) $team->course->team_size_min;
        $activeCount = $activeRecords->count();

        return view('teams.show', compact(
            'team', 'actor', 'isInstructor', 'activeRecords', 'history', 'assignable',
            'otherTeams', 'canSeeCode', 'locked', 'max', 'min', 'activeCount'
        ));
    }

    /** Student joins with an invite code. */
    public function join(Request $request): RedirectResponse
    {
        $request->validate(['invite_code' => ['required', 'string', 'max:32']]);

        try {
            $team = $this->teams->joinWithInviteCode($request->input('invite_code'), $this->actor());
        } catch (DomainException $e) {
            return redirect()->route('teams.index')->with('error', $e->getMessage());
        }

        return redirect()->route('teams.show', $team->id)->with('success', "You joined {$team->name}.");
    }

    /** Instructor assigns a student. */
    public function assign(Request $request, int $teamId): RedirectResponse
    {
        $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);

        $team    = Team::findOrFail($teamId);
        $student = User::findOrFail($request->input('user_id'));

        return $this->run(
            fn () => $this->teams->assignMember($team, $student, $this->actor()),
            "{$student->name} was added to {$team->name}.",
            $teamId
        );
    }

    public function remove(Request $request, int $teamId): RedirectResponse
    {
        $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);

        $team   = Team::findOrFail($teamId);
        $member = User::findOrFail($request->input('user_id'));

        return $this->run(
            fn () => $this->teams->removeMember($team, $member, $this->actor()),
            "{$member->name} was removed from {$team->name}.",
            $teamId
        );
    }

    public function leader(Request $request, int $teamId): RedirectResponse
    {
        $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);

        $team   = Team::findOrFail($teamId);
        $member = User::findOrFail($request->input('user_id'));

        return $this->run(
            fn () => $this->teams->setLeader($team, $member, $this->actor()),
            "{$member->name} is now the leader of {$team->name}.",
            $teamId
        );
    }

    public function transfer(Request $request, int $teamId): RedirectResponse
    {
        $request->validate([
            'user_id'    => ['required', 'integer', 'exists:users,id'],
            'to_team_id' => ['required', 'integer', 'exists:teams,id'],
        ]);

        $from   = Team::findOrFail($teamId);
        $to     = Team::findOrFail($request->input('to_team_id'));
        $member = User::findOrFail($request->input('user_id'));

        return $this->run(
            fn () => $this->teams->transferMember($from, $to, $member, $this->actor()),
            "{$member->name} was transferred from {$from->name} to {$to->name}.",
            $teamId
        );
    }

    public function lock(Request $request, int $teamId): RedirectResponse
    {
        $request->validate(['lock_date' => ['nullable', 'date']]);

        $team = Team::findOrFail($teamId);

        return $this->run(
            fn () => $this->teams->lock($team, $request->input('lock_date'), $this->actor()),
            'Membership lock saved for ' . $team->name . '.',
            $teamId
        );
    }

    public function unlock(int $teamId): RedirectResponse
    {
        $team = Team::findOrFail($teamId);

        return $this->run(
            fn () => $this->teams->unlock($team, $this->actor()),
            $team->name . ' is unlocked.',
            $teamId
        );
    }

    // ------------------------------------------------------------------

    /** Run a service action; show the rule message if the service refuses. */
    private function run(Closure $action, string $successMessage, int $teamId): RedirectResponse
    {
        try {
            $action();
        } catch (DomainException $e) {
            return redirect()->route('teams.show', $teamId)->with('error', $e->getMessage());
        }

        return redirect()->route('teams.show', $teamId)->with('success', $successMessage);
    }

    /** The acting user: the "Actor" chosen in the top menu (same as the other features). */
    private function actor(): User
    {
        $user = User::find((int) session('active_user_id', 1));

        if (!$user && auth()->check()) {
            $user = auth()->user();
        }

        abort_unless($user, 403, 'No active user. Pick an Actor in the top menu.');

        return $user;
    }

    private function isInstructor(User $user): bool
    {
        return in_array($user->role, ['instructor', 'admin'], true);
    }
}
