@extends('layouts.app')

@section('title', $team->name . ' — Team F2 | FairShare')

@section('content')
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
    <div>
        <h1 class="h2 mb-1">{{ $team->name }}</h1>
        <p class="text-muted mb-0">{{ $team->course->code }} &middot; {{ $team->course->title }}</p>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('teams.index') }}" class="btn btn-outline-secondary">&larr; All Teams</a>
        <a href="{{ route('charters.show', $team->id) }}"
   class="btn btn-outline-dark">Charter (F3)</a>
        <a href="{{ route('pulse.show', $team->id) }}" class="btn btn-outline-dark">Team Pulse (F5)</a>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="card shadow-sm border-0 h-100"><div class="card-body">
            <div class="text-muted small">Members</div>
            <div class="h4 mb-0">{{ $activeCount }} / {{ $max }}</div>
            @if($activeCount < $min)
                <div class="small text-warning">Needs {{ $min - $activeCount }} more (minimum {{ $min }})</div>
            @endif
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm border-0 h-100"><div class="card-body">
            <div class="text-muted small">Membership</div>
            @if($locked)
                <span class="badge bg-danger fs-6">Locked</span>
            @else
                <span class="badge bg-success fs-6">Open</span>
            @endif
            @if($team->locked_at)
                <div class="small text-muted mt-1">
                    {{ $locked ? 'Locked since' : 'Locks on' }} {{ $team->locked_at->format('d M Y H:i') }}
                </div>
            @endif
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm border-0 h-100"><div class="card-body">
            <div class="text-muted small">Leader</div>
            <div class="h5 mb-0">{{ $team->leader->name ?? 'Unassigned' }}</div>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm border-0 h-100"><div class="card-body">
            <div class="text-muted small">Invite code</div>
            @if($canSeeCode)
                <div class="h5 mb-0"><code>{{ $team->invite_code }}</code></div>
            @else
                <div class="text-muted">Only members and instructors can see it</div>
            @endif
        </div></div>
    </div>
</div>

<div class="card shadow-sm border-0 bg-white mb-4">
    <div class="card-body">
        <h2 class="h5 mb-3">Current members</h2>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                    <tr><th>Name</th><th>Role</th><th>Joined</th><th>Leader</th>@if($isInstructor)<th>Instructor actions</th>@endif</tr>
                </thead>
                <tbody>
                @forelse($activeRecords as $record)
                    <tr>
                        <td><strong>{{ $record->user->name }}</strong></td>
                        <td>{{ $record->role_title }}</td>
                        <td>{{ $record->joined_at->format('d M Y H:i') }}</td>
                        <td>
                            @if((int) $team->leader_id === (int) $record->user_id)
                                <span class="badge bg-dark">Leader</span>
                            @endif
                        </td>
                        @if($isInstructor)
                            <td>
                                <div class="d-flex flex-wrap gap-2">
                                    @if((int) $team->leader_id !== (int) $record->user_id)
                                        <form method="POST" action="{{ route('teams.leader', $team->id) }}">
                                            @csrf
                                            <input type="hidden" name="user_id" value="{{ $record->user_id }}">
                                            <button type="submit" class="btn btn-sm btn-outline-dark">Make leader</button>
                                        </form>
                                    @endif

                                    @if(!$locked && $otherTeams->isNotEmpty())
                                        <form method="POST" action="{{ route('teams.transfer', $team->id) }}" class="d-flex gap-1">
                                            @csrf
                                            <input type="hidden" name="user_id" value="{{ $record->user_id }}">
                                            <select name="to_team_id" class="form-select form-select-sm" required>
                                                @foreach($otherTeams as $other)
                                                    <option value="{{ $other->id }}">{{ $other->name }}</option>
                                                @endforeach
                                            </select>
                                            <button type="submit" class="btn btn-sm btn-outline-primary">Transfer</button>
                                        </form>
                                    @endif

                                    @if(!$locked)
                                        <form method="POST" action="{{ route('teams.remove', $team->id) }}">
                                            @csrf
                                            <input type="hidden" name="user_id" value="{{ $record->user_id }}">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Remove</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-muted text-center py-3">No members yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@if($isInstructor)
<div class="row g-4 mb-4">
    <div class="col-md-6">
        <div class="card shadow-sm border-0 bg-white h-100"><div class="card-body">
            <h2 class="h5 mb-3">Assign a student</h2>
            @if($assignable->isEmpty())
                <p class="text-muted mb-0">Every student is already in a team for this course.</p>
            @else
                <form method="POST" action="{{ route('teams.assign', $team->id) }}" class="d-flex gap-2">
                    @csrf
                    <select name="user_id" class="form-select" required>
                        @foreach($assignable as $student)
                            <option value="{{ $student->id }}">{{ $student->name }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn btn-primary">Assign</button>
                </form>
            @endif
        </div></div>
    </div>
    <div class="col-md-6">
        <div class="card shadow-sm border-0 bg-white h-100"><div class="card-body">
            <h2 class="h5 mb-3">Lock membership</h2>
            <form method="POST" action="{{ route('teams.lock', $team->id) }}" class="row g-2 align-items-end">
                @csrf
                <div class="col-sm-7">
                    <label class="form-label small mb-1">Lock on date (leave empty to lock now)</label>
                    <input type="date" name="lock_date" class="form-control">
                </div>
                <div class="col-auto"><button type="submit" class="btn btn-danger">Lock</button></div>
            </form>
            @if($team->locked || $team->locked_at)
                <form method="POST" action="{{ route('teams.unlock', $team->id) }}" class="mt-2">
                    @csrf
                    <button type="submit" class="btn btn-outline-success btn-sm">Unlock team</button>
                </form>
            @endif
            <p class="text-muted small mt-2 mb-0">A locked team rejects joins, assignments, removals and transfers.</p>
        </div></div>
    </div>
</div>
@endif

<div class="card shadow-sm border-0 bg-white">
    <div class="card-body">
        <h2 class="h5 mb-1">Membership and transfer history</h2>
        <p class="text-muted small">Every team these members have been in, with dates.</p>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light">
                    <tr><th>Member</th><th>Team</th><th>Joined</th><th>Left</th><th>Status</th></tr>
                </thead>
                <tbody>
                @foreach($history as $row)
                    <tr>
                        <td>{{ $row->user->name }}</td>
                        <td>{{ $row->team->name }}</td>
                        <td>{{ $row->joined_at->format('d M Y H:i') }}</td>
                        <td>{{ $row->left_at ? $row->left_at->format('d M Y H:i') : '—' }}</td>
                        <td>
                            @if($row->left_at)
                                <span class="badge bg-secondary">Left</span>
                            @else
                                <span class="badge bg-success">Current</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
