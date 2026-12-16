@extends('layouts.app')

@section('title', 'Meetings - ' . $team->name)

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 mb-1">{{ $team->name }} Meetings</h1>
        <p class="text-muted mb-0">Attendance, check-in codes, minutes, and action items.</p>
    </div>
    @if($team->leader_id == session('active_user_id', 1))
        <a class="btn btn-primary" href="{{ route('meetings.create', $team->id) }}">Create Meeting</a>
    @endif
</div>

<div class="table-responsive">
    <table class="table align-middle">
        <thead><tr><th>Meeting</th><th>Scheduled</th><th>Attendance</th><th>Action Items</th><th></th></tr></thead>
        <tbody>
        @forelse($meetings as $meeting)
            <tr>
                <td><strong>{{ $meeting->title }}</strong></td>
                <td>{{ $meeting->starts_at }}</td>
                <td>{{ $meeting->attendances->count() }}</td>
                <td>{{ $meeting->actionItems->count() }}</td>
                <td><a class="btn btn-sm btn-outline-primary" href="{{ route('meetings.show', $meeting->id) }}">Open</a></td>
            </tr>
        @empty
            <tr><td colspan="5" class="text-muted">No meetings have been created.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection
