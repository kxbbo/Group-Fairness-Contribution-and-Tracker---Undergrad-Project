@extends('layouts.app')

@section('title', 'Teams — F2 | FairShare')

@section('content')
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
    <div>
        <h1 class="h2 mb-1">F2: Team Formation and Management</h1>
        <p class="text-muted mb-0">Teams are formed by instructor assignment or by joining with an invite code. Size limits and locking are enforced.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('home') }}" class="btn btn-outline-secondary">&larr; Back to Home</a>
        @if($isInstructor)
            <a href="{{ route('teams.create') }}" class="btn btn-primary">+ New Team</a>
        @endif
    </div>
</div>

@if($actor->role === 'student')
    <div class="card shadow-sm border-0 bg-white mb-4">
        <div class="card-body">
            <h2 class="h5 mb-3">Join a team with an invite code</h2>
            <form method="POST" action="{{ route('teams.join') }}" class="row g-2 align-items-end">
                @csrf
                <div class="col-sm-6 col-md-4">
                    <label class="form-label">Invite code</label>
                    <input type="text" name="invite_code" class="form-control text-uppercase" placeholder="e.g. ALPHA470" required>
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-success">Join team</button>
                </div>
            </form>
            <p class="text-muted small mt-2 mb-0">Acting as <strong>{{ $actor->name }}</strong>. The rules: team must not be locked or full, and you can be in only one team per course.</p>
        </div>
    </div>
@endif

<div class="table-responsive">
    <table class="table table-bordered bg-white align-middle">
        <thead class="table-light">
            <tr>
                <th>Team</th>
                <th>Course</th>
                <th>Leader</th>
                <th>Members</th>
                <th>Status</th>
                <th>Invite code</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
        @forelse($teams as $team)
            <tr>
                <td><strong>{{ $team->name }}</strong></td>
                <td>{{ $team->course->code }}</td>
                <td>{{ $team->leader->name ?? 'Unassigned' }}</td>
                <td>{{ $team->active_members_count }} / {{ $team->course->team_size_max }}</td>
                <td>
                    @if($team->isLocked())
                        <span class="badge bg-danger">Locked</span>
                    @else
                        <span class="badge bg-success">Open</span>
                    @endif
                </td>
                <td>
                    @if($isInstructor || in_array($team->id, $myTeamIds))
                        <code>{{ $team->invite_code }}</code>
                    @else
                        <span class="text-muted">hidden</span>
                    @endif
                </td>
                <td><a href="{{ route('teams.show', $team->id) }}" class="btn btn-sm btn-outline-primary">Open</a></td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-center text-muted py-4">No teams yet. An instructor can create one.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection
