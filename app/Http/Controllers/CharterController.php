<?php

namespace App\Http\Controllers;

use App\Models\Charter;
use App\Models\Team;
use App\Models\User;
use App\Services\CharterService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** F3: Digital Team Charter (Member 1) */
class CharterController extends Controller
{
    public function __construct(private CharterService $charters)
    {
    }

    /** Overview: instructor sees every team, a student sees only their own teams. */
    public function index(): View
    {
        $actor = $this->actor();

        $teams = Team::with('course')->orderBy('name')->get()
            ->filter(fn (Team $team) => $this->isInstructor($actor) || $this->charters->isMember($team, $actor));

        $rows = $teams->map(function (Team $team) {
            $charter = Charter::where('team_id', $team->id)->first();
            if ($charter) {
                $this->charters->syncFullAcceptance($charter);
            }

            return [
                'team'    => $team,
                'charter' => $charter,
                'pending' => $charter ? $this->charters->pendingMembers($team, $charter) : collect(),
            ];
        });

        return view('charters.index', compact('rows'));
    }

    public function show(int $teamId): View
    {
        $actor    = $this->actor();
        $team     = Team::with('course')->findOrFail($teamId);
        $isMember = $this->charters->isMember($team, $actor);

        abort_unless($isMember || $this->isInstructor($actor), 403, 'This charter belongs to another team.');

        $charter     = Charter::where('team_id', $team->id)->first();
        $pending     = collect();
        $acceptances = collect();

        if ($charter) {
            $this->charters->syncFullAcceptance($charter);
            $pending     = $this->charters->pendingMembers($team, $charter);
            $acceptances = $charter->acceptances()->with('user')
                ->where('charter_version', $charter->version)->orderBy('accepted_at')->get();
        }

        $canEdit   = $isMember && (!$charter || !$charter->is_fully_accepted);
        $canAccept = $isMember && $charter && $pending->contains('id', $actor->id);

        return view('charters.show', compact('team', 'charter', 'pending', 'acceptances', 'canEdit', 'canAccept'));
    }

    public function save(Request $request, int $teamId): RedirectResponse
    {
        $data = $request->validate([
            'roles_description' => ['required', 'string', 'max:3000'],
            'meeting_times'     => ['required', 'string', 'max:1000'],
            'late_policy'       => ['required', 'string', 'max:2000'],
        ]);

        try {
            $this->charters->save(Team::findOrFail($teamId), $data, $this->actor());
        } catch (DomainException $e) {
            return redirect()->route('charters.show', $teamId)->with('error', $e->getMessage());
        }

        return redirect()->route('charters.show', $teamId)->with('success', 'Charter saved.');
    }

    public function accept(Request $request, int $teamId): RedirectResponse
    {
        $request->validate(['version' => ['required', 'integer'], 'agree' => ['accepted']]);

        try {
            $this->charters->accept(Team::findOrFail($teamId), (int) $request->input('version'), $this->actor(), $request->ip());
        } catch (DomainException $e) {
            return redirect()->route('charters.show', $teamId)->with('error', $e->getMessage());
        }

        return redirect()->route('charters.show', $teamId)->with('success', 'You accepted the charter.');
    }

    private function actor(): User
    {
        $user = User::find((int) session('active_user_id', 1));
        abort_unless($user, 403, 'No active user. Pick an Actor in the top menu.');

        return $user;
    }

    private function isInstructor(User $user): bool
    {
        return in_array($user->role, ['instructor', 'admin'], true);
    }
}
