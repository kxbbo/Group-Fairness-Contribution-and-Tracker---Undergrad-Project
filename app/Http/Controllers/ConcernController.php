<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Concern;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * F19: Confidential Student Concern Reporting & Instructor Resolution (Member 4)
 * Enforces strict privacy: concerns are visible ONLY to the author and instructors/admins.
 */
class ConcernController extends Controller
{
    private function getActiveUser(): User
    {
        $userId = session('active_user_id');
        if (!$userId && function_exists('auth')) {
            try {
                $userId = auth()->id();
            } catch (\Throwable $e) {
                $userId = null;
            }
        }
        $user = $userId ? User::find((int) $userId) : null;
        if (!$user) {
            $user = User::first() ?? new User(['id' => 1, 'name' => 'Default User', 'role' => 'student']);
        }
        return $user;
    }

    private function isInstructor(User $user): bool
    {
        return in_array((string) $user->role, ['instructor', 'admin'], true);
    }

    private function userTeams(User $activeUser)
    {
        $allTeams = Team::with(['course', 'leader', 'members'])->orderBy('id')->get();
        if ($this->isInstructor($activeUser)) {
            return $allTeams;
        }

        $uid = (int) $activeUser->id;
        return $allTeams->filter(function (Team $team) use ($uid): bool {
            if ((int) $team->leader_id === $uid) {
                return true;
            }
            return $team->members && $team->members->contains('id', $uid);
        })->values();
    }

    /**
     * List confidential concerns:
     * - Instructor/Admin: sees all concerns across teams (with status filter).
     * - Student: sees STRICTLY their own submitted concerns (never teammates' concerns).
     */
    public function index(Request $request): View
    {
        $activeUser = $this->getActiveUser();
        $isInstructor = $this->isInstructor($activeUser);
        $teams = $this->userTeams($activeUser);
        $statusFilter = trim((string) $request->input('status', ''));

        if ($isInstructor) {
            $concerns = Concern::with(['user', 'team.course', 'responder'])
                ->orderByDesc('created_at')
                ->get();
        } else {
            // SRS F19 Confidentiality Guarantee: author ONLY
            $concerns = Concern::with(['user', 'team.course', 'responder'])
                ->where('user_id', '=', (int) $activeUser->id)
                ->orderByDesc('created_at')
                ->get();
        }

        if ($statusFilter !== '' && array_key_exists($statusFilter, Concern::STATUSES)) {
            $concerns = $concerns->filter(fn (Concern $c): bool => $c->status === $statusFilter)->values();
        }

        return view('concerns.index', [
            'activeUser' => $activeUser,
            'isInstructor' => $isInstructor,
            'teams' => $teams,
            'concerns' => $concerns,
            'statusFilter' => $statusFilter,
            'statuses' => Concern::STATUSES,
        ]);
    }

    /**
     * Store a new confidential concern submitted by a team member.
     */
    public function store(Request $request): RedirectResponse
    {
        $activeUser = $this->getActiveUser();
        if ($this->isInstructor($activeUser)) {
            return redirect()->route('concerns.index')
                ->with('error', 'Switch to a Student actor to submit a student concern.');
        }

        $validated = $request->validate([
            'team_id' => ['required', 'integer'],
            'subject' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
        ]);

        $teamId = (int) $validated['team_id'];
        $allowedTeams = $this->userTeams($activeUser);
        $team = $allowedTeams->firstWhere('id', $teamId);

        if (!$team) {
            return redirect()->route('concerns.index')
                ->with('error', 'You can only raise concerns for teams you belong to.');
        }

        $concern = Concern::create([
            'user_id' => (int) $activeUser->id,
            'team_id' => (int) $team->id,
            'subject' => trim((string) $validated['subject']),
            'message' => trim((string) $validated['message']),
            'status' => Concern::STATUS_PENDING,
        ]);

        try {
            AuditLog::create([
                'actor_id' => (int) $activeUser->id,
                'action' => 'concern_submitted',
                'entity_type' => 'Concern',
                'entity_id' => (int) $concern->id,
                'old_values' => null,
                'new_values' => json_encode(['team_id' => (int) $team->id, 'status' => Concern::STATUS_PENDING]),
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 255) : null,
            ]);
        } catch (\Throwable $e) {
            // Keep concern submission resilient
        }

        return redirect()->route('concerns.index')
            ->with('success', 'Your confidential concern has been submitted privately to the course instructor.');
    }

    /**
     * Instructor response & status update on a concern.
     */
    public function respond(Request $request, int $concernId): RedirectResponse
    {
        $activeUser = $this->getActiveUser();
        if (!$this->isInstructor($activeUser)) {
            return redirect()->route('concerns.index')
                ->with('error', 'Only instructors can respond to or update concern status.');
        }

        $concern = Concern::find($concernId);
        if (!$concern) {
            return redirect()->route('concerns.index')->with('error', 'Concern record not found.');
        }

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:pending,under_review,resolved,dismissed'],
            'instructor_response' => ['required', 'string', 'max:5000'],
        ]);

        $newStatus = trim((string) $validated['status']);
        $responseText = trim((string) $validated['instructor_response']);
        if ($responseText === '') {
            return redirect()->route('concerns.index')->with('error', 'Instructor response text is required.');
        }

        $concern->update([
            'status' => $newStatus,
            'instructor_response' => $responseText,
            'responded_by' => (int) $activeUser->id,
            'responded_at' => date('Y-m-d H:i:s'),
        ]);

        try {
            AuditLog::create([
                'actor_id' => (int) $activeUser->id,
                'action' => 'concern_responded',
                'entity_type' => 'Concern',
                'entity_id' => (int) $concern->id,
                'old_values' => null,
                'new_values' => json_encode(['status' => $newStatus]),
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 255) : null,
            ]);
        } catch (\Throwable $e) {
            // Keep resilient
        }

        return redirect()->route('concerns.index')
            ->with('success', 'Concern #' . $concern->id . ' updated to ' . Concern::STATUSES[$newStatus] . '.');
    }
}
