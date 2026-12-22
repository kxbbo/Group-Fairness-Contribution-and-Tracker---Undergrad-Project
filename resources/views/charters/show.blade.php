@extends('layouts.app')

@section('title', $team->name . ' — Charter F3 | FairShare')

@section('content')
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
    <div>
        <h1 class="h2 mb-1">{{ $team->name }} charter</h1>
        <p class="text-muted mb-0">
            {{ $team->course->code }}
            @if($charter)
                &middot; version {{ $charter->version }}
                &middot; {{ $charter->is_fully_accepted ? 'Fully accepted (read only)' : 'Waiting for acceptance' }}
            @endif
        </p>
    </div>
    <a href="{{ route('teams.show', $team->id) }}" class="btn btn-outline-secondary">&larr; Team</a>
</div>

@if($charter)
<div class="card shadow-sm border-0 bg-white mb-4"><div class="card-body">
    <h2 class="h5">Roles</h2>
    <p style="white-space: pre-line">{{ $charter->roles_description }}</p>
    <h2 class="h5">Meeting times</h2>
    <p style="white-space: pre-line">{{ $charter->meeting_times }}</p>
    <h2 class="h5">Late-work policy</h2>
    <p style="white-space: pre-line" class="mb-0">{{ $charter->late_policy }}</p>
</div></div>
@else
    <div class="alert alert-info">No charter has been written yet.</div>
@endif

@if($canAccept)
<form method="POST" action="{{ route('charters.accept', $team->id) }}" class="card shadow-sm border-0 bg-white mb-4">
    <div class="card-body">
        @csrf
        <input type="hidden" name="version" value="{{ $charter->version }}">
        <div class="form-check mb-2">
            <input class="form-check-input" type="checkbox" name="agree" value="1" id="agree" required>
            <label class="form-check-label" for="agree">I have read and accept version {{ $charter->version }}.</label>
        </div>
        <button type="submit" class="btn btn-success">Accept charter</button>
    </div>
</form>
@endif

@if($charter)
<div class="row g-4 mb-4">
    <div class="col-md-6"><div class="card shadow-sm border-0 bg-white h-100"><div class="card-body">
        <h2 class="h5">Accepted</h2>
        <ul class="mb-0">
            @forelse($acceptances as $row)
                <li>{{ $row->user->name }} &middot; {{ $row->accepted_at->format('d M Y H:i') }}</li>
            @empty
                <li class="text-muted">Nobody yet.</li>
            @endforelse
        </ul>
    </div></div></div>
    <div class="col-md-6"><div class="card shadow-sm border-0 bg-white h-100"><div class="card-body">
        <h2 class="h5">Not accepted yet</h2>
        <ul class="mb-0">
            @forelse($pending as $member)
                <li>{{ $member->name }}</li>
            @empty
                <li class="text-muted">Everyone has accepted.</li>
            @endforelse
        </ul>
    </div></div></div>
</div>
@endif

@if($canEdit)
<div class="card shadow-sm border-0 bg-white"><div class="card-body">
    <h2 class="h5">{{ $charter ? 'Edit charter' : 'Write the charter' }}</h2>
    @if($charter)
        <p class="text-muted small">Saving a change creates a new version and everyone must accept again.</p>
    @endif
    <form method="POST" action="{{ route('charters.save', $team->id) }}">
        @csrf
        @foreach(['roles_description' => 'Roles', 'meeting_times' => 'Meeting times', 'late_policy' => 'Late-work policy'] as $field => $label)
            <div class="mb-3">
                <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                <textarea class="form-control" rows="3" name="{{ $field }}" id="{{ $field }}" required>{{ old($field, $charter?->$field) }}</textarea>
            </div>
        @endforeach
        <button type="submit" class="btn btn-primary">Save charter</button>
    </form>
</div></div>
@endif
@endsection
