<?php

namespace App\Http\Controllers;

use App\Models\Meeting;
use App\Models\MeetingActionItem;
use App\Models\MeetingAttendance;
use App\Models\Task;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MeetingController extends Controller
{
    public function teams(): View
    {
        $teams = Team::with(['leader', 'members', 'meetings'])->get();
        return view('meetings.teams', compact('teams'));
    }

    public function index(int $teamId): View
    {
        $team = Team::with(['leader', 'members'])->findOrFail($teamId);
        $meetings = Meeting::query()
            ->with(['attendances', 'actionItems'])
            ->where('team_id', $teamId)
            ->orderByDesc('starts_at')
            ->get();

        return view('meetings.index', compact('team', 'meetings'));
    }

    public function create(int $teamId): View
    {
        $team = Team::with(['leader', 'members'])->findOrFail($teamId);
        abort_unless($this->isTeamLeader($team), 403);

        return view('meetings.create', compact('team'));
    }

    public function store(Request $request, int $teamId): RedirectResponse
    {
        $team = Team::findOrFail($teamId);
        abort_unless($this->isTeamLeader($team), 403);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'agenda' => ['required', 'string', 'max:5000'],
            'starts_at' => ['required', 'date'],
        ]);

        $code = $this->generateCode();
        $meeting = Meeting::create([
            'team_id' => $team->id,
            'title' => $validated['title'],
            'agenda' => $validated['agenda'],
            'minutes' => null,
            'check_in_code' => $code,
            'code_expires_at' => Carbon::now()->addHour(),
            'starts_at' => Carbon::parse($validated['starts_at']),
            'ends_at' => null,
        ]);

        return redirect()->route('meetings.show', $meeting->id)
            ->with('success', "Meeting created. The active check-in code is {$code}.")
            ->with('meeting_code', $code);
    }

    public function show(int $meetingId): View
    {
        $meeting = Meeting::with([
            'team.leader',
            'team.members',
            'attendances.user',
            'actionItems.assignee',
            'actionItems.task',
        ])->findOrFail($meetingId);

        $activeUserId = $this->activeUserId();
        $isLeader = (int) $meeting->team->leader_id === $activeUserId;
        $isMember = $this->isTeamMember($meeting->team, $activeUserId);

        abort_unless($isLeader || $isMember, 403);

        $teamMembers = $meeting->team->members;
        if ($meeting->team->leader && !$teamMembers->contains('id', $meeting->team->leader->id)) {
            $teamMembers->push($meeting->team->leader);
        }

        $alreadyCheckedIn = $meeting->attendances
            ->contains(fn ($attendance) => (int) $attendance->user_id === $activeUserId);

        return view('meetings.show', compact(
            'meeting',
            'teamMembers',
            'isLeader',
            'isMember',
            'alreadyCheckedIn'
        ));
    }

    public function rotateCode(int $meetingId): RedirectResponse
    {
        $meeting = Meeting::with('team')->findOrFail($meetingId);
        abort_unless($this->isTeamLeader($meeting->team), 403);

        $code = $this->generateCode();
        $meeting->update([
            'check_in_code' => $code,
            'code_expires_at' => Carbon::now()->addHour(),
        ]);

        return redirect()->route('meetings.show', $meeting->id)
            ->with('success', "Check-in code rotated. The new code is {$code}.")
            ->with('meeting_code', $code);
    }

    public function checkIn(Request $request, int $meetingId): RedirectResponse
    {
        $meeting = Meeting::with('team.members', 'attendances')->findOrFail($meetingId);
        $activeUserId = $this->activeUserId();

        abort_unless($this->isTeamMember($meeting->team, $activeUserId), 403);

        $validated = $request->validate([
            'check_in_code' => ['required', 'string', 'max:32'],
        ]);

        if (!$meeting->isCheckInCodeValid($validated['check_in_code'])) {
            return back()
                ->withErrors(['check_in_code' => 'The check-in code is invalid or has expired.'])
                ->withInput();
        }

        $alreadyCheckedIn = MeetingAttendance::query()
            ->where('meeting_id', $meeting->id)
            ->where('user_id', $activeUserId)
            ->exists();

        if ($alreadyCheckedIn) {
            return back()->withErrors(['check_in_code' => 'You have already checked in to this meeting.']);
        }

        MeetingAttendance::create([
            'meeting_id' => $meeting->id,
            'user_id' => $activeUserId,
            'check_in_time' => Carbon::now(),
            'status' => 'present',
        ]);

        return redirect()->route('meetings.show', $meeting->id)
            ->with('success', 'Attendance recorded successfully.');
    }

    public function updateMinutes(Request $request, int $meetingId): RedirectResponse
    {
        $meeting = Meeting::with('team')->findOrFail($meetingId);
        abort_unless($this->isTeamLeader($meeting->team), 403);

        $validated = $request->validate([
            'minutes' => ['required', 'string', 'max:10000'],
            'ends_at' => ['nullable', 'date'],
        ]);

        $meeting->update([
            'minutes' => $validated['minutes'],
            'ends_at' => !empty($validated['ends_at']) ? Carbon::parse($validated['ends_at']) : Carbon::now(),
        ]);

        return redirect()->route('meetings.show', $meeting->id)
            ->with('success', 'Meeting minutes saved.');
    }

    public function storeActionItem(Request $request, int $meetingId): RedirectResponse
    {
        $meeting = Meeting::with('team')->findOrFail($meetingId);
        abort_unless($this->isTeamLeader($meeting->team), 403);

        $validated = $request->validate([
            'item_description' => ['required', 'string', 'max:1000'],
            'assignee_id' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id'),
            ],
            'due_date' => ['nullable', 'date'],
        ]);

        if (!empty($validated['assignee_id'])) {
            abort_unless(
                $this->isTeamMember($meeting->team, (int) $validated['assignee_id']),
                422
            );
        }

        MeetingActionItem::create([
            'meeting_id' => $meeting->id,
            'converted_task_id' => null,
            'assignee_id' => $validated['assignee_id'] ?? null,
            'item_description' => $validated['item_description'],
            'due_date' => $validated['due_date'] ?? null,
        ]);

        return redirect()->route('meetings.show', $meeting->id)
            ->with('success', 'Action item recorded.');
    }

    public function convertActionItem(int $meetingId, int $actionItemId): RedirectResponse
    {
        $meeting = Meeting::with('team')->findOrFail($meetingId);
        abort_unless($this->isTeamLeader($meeting->team), 403);

        $actionItem = MeetingActionItem::query()
            ->where('meeting_id', $meeting->id)
            ->findOrFail($actionItemId);

        if (!empty($actionItem->converted_task_id)) {
            return redirect()->route('meetings.show', $meeting->id)
                ->with('info', 'This action item has already been converted to a task.');
        }

        $task = Task::create([
            'team_id' => $meeting->team_id,
            'milestone_id' => null,
            'assignee_id' => $actionItem->assignee_id,
            'title' => substr(trim($actionItem->item_description), 0, 255),
            'description' => 'Created from meeting action item: ' . $actionItem->item_description,
            'difficulty_weight' => 1,
            'status' => Task::STATUS_TO_DO,
            'due_date' => $actionItem->due_date,
        ]);

        $actionItem->update(['converted_task_id' => $task->id]);

        return redirect()->route('meetings.show', $meeting->id)
            ->with('success', "Action item converted to task #{$task->id}.");
    }

    private function isTeamLeader(Team $team): bool
    {
        return (int) $team->leader_id === $this->activeUserId();
    }

    private function isTeamMember(Team $team, int $userId): bool
    {
        if ((int) $team->leader_id === $userId) {
            return true;
        }

        return TeamMember::query()
            ->where('team_id', $team->id)
            ->where('user_id', $userId)
            ->whereNull('left_at')
            ->exists();
    }

    private function activeUserId(): int
    {
        $userId = auth()->id();
        abort_unless($userId !== null, 401);
        return (int) $userId;
    }

    private function generateCode(): string
    {
        return strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
    }
}
