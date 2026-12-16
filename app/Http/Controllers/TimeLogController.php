<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\TimeLog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TimeLogController extends Controller
{
    public function index(): View
    {
        $userId = auth()->id();
        abort_unless($userId !== null, 401);

        $leaderTeamIds = Team::query()
            ->where('leader_id', $userId)
            ->select('id');

        $teamMemberIds = TeamMember::query()
            ->whereNull('left_at')
            ->whereIn('team_id', $leaderTeamIds)
            ->pluck('user_id');

        $timeLogs = TimeLog::query()
            ->with(['user', 'task'])
            ->where(function (Builder $query) use ($userId, $teamMemberIds): void {
                $query->where('user_id', $userId)
                    ->orWhereIn('user_id', $teamMemberIds);
            })
            ->latest('start_time')
            ->get();

        return view('time-logs.index', compact('timeLogs'));
    }

    public function create(): View
    {
        $userId = auth()->id();
        abort_unless($userId !== null, 401);

        $tasks = Task::query()
            ->where('assignee_id', $userId)
            ->orderBy('title')
            ->get();

        return view('time-logs.create', compact('tasks'));
    }

    public function store(Request $request): RedirectResponse
    {
        $userId = auth()->id();
        abort_unless($userId !== null, 401);

        $validated = $request->validate([
            'start_time' => ['required', 'date'],
            'end_time' => ['required', 'date', 'after:start_time'],
            'task_id' => [
                'required',
                'integer',
                Rule::exists('tasks', 'id')->where('assignee_id', $userId),
            ],
            'description' => ['nullable', 'string'],
            'evidence_file_id' => [
                'nullable',
                'integer',
                Rule::exists('evidence_files', 'id')->where('task_id', $request->input('task_id')),
            ],
        ]);

        $startTime = Carbon::parse($validated['start_time']);
        $endTime = Carbon::parse($validated['end_time']);
        $durationMinutes = (int) $startTime->diffInMinutes($endTime);

        $overlapsExistingLog = TimeLog::query()
            ->where('user_id', $userId)
            ->where('start_time', '<', $endTime)
            ->where('end_time', '>', $startTime)
            ->exists();

        if ($overlapsExistingLog) {
            return back()
                ->withErrors(['start_time' => 'This time period overlaps an existing time log.'])
                ->withInput();
        }

        $today = Carbon::today();
        $minutesLoggedToday = TimeLog::query()
            ->where('user_id', $userId)
            ->whereDate('start_time', $today->toDateString())
            ->sum('duration_minutes');

        if ($minutesLoggedToday + $durationMinutes > 960) {
            return back()
                ->withErrors(['end_time' => 'Logging this time would exceed the 16-hour daily limit.'])
                ->withInput();
        }

        TimeLog::create([
            'user_id' => $userId,
            'task_id' => $validated['task_id'],
            'start_time' => $startTime,
            'end_time' => $endTime,
            'duration_minutes' => $durationMinutes,
            'description' => $validated['description'] ?? null,
            'has_evidence' => !empty($validated['evidence_file_id']),
            'status' => 'pending',
        ]);

        return redirect()
            ->route('time-logs.index')
            ->with('success', 'Time log submitted successfully.');
    }

    public function approve(TimeLog $timeLog): RedirectResponse
    {
        $userId = auth()->id();
        abort_unless($userId !== null, 401);

        // TODO: Replace this with the canonical Team Leader authorization check if the leadership rules change.
        $isTeamLeaderForMember = Team::query()
            ->where('leader_id', $userId)
            ->whereHas('members', function (Builder $query) use ($timeLog): void {
                $query->where('users.id', $timeLog->user_id);
            })
            ->exists();

        abort_unless($isTeamLeaderForMember, 403);

        $timeLog->update([
            'status' => 'approved',
            'approved_by' => $userId,
            'approved_at' => Carbon::now(),
        ]);

        return back()->with('success', 'Time log approved successfully.');
    }
}
