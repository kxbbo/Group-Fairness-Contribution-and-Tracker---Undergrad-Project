@extends('layouts.app')

@section('title', 'F13: Meeting Teams')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 mb-1">F13: Meeting Attendance and Action Items</h1>
        <p class="text-muted mb-0">Select a team to manage meetings and attendance.</p>
    </div>
</div>

<div class="row g-3">
    @forelse($teams as $team)
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-body">
                    <h2 class="h5">{{ $team->name }}</h2>
                    <p class="text-muted mb-3">{{ $team->members->count() }} active members</p>
                    <a class="btn btn-primary" href="{{ route('meetings.index', $team->id) }}">Open Meetings</a>
                </div>
            </div>
        </div>
    @empty
        <div class="col-12"><div class="alert alert-info">No teams are available.</div></div>
    @endforelse
</div>
@endsection
