@extends('layouts.app')

@section('title', $meeting->title)

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <a href="{{ route('meetings.index', $meeting->team_id) }}" class="btn btn-outline-secondary btn-sm">&larr; Meetings</a>
        <h1 class="h3 mt-3 mb-1">{{ $meeting->title }}</h1>
        <p class="text-muted mb-0">{{ $meeting->starts_at }}</p>
    </div>
    @if($isLeader)
        <form method="POST" action="{{ route('meetings.rotateCode', $meeting->id) }}">
            @csrf
            <button class="btn btn-warning" type="submit">Rotate Check-in Code</button>
        </form>
    @endif
</div>

@if($isLeader)
<div class="card mb-4 border-primary">
    <div class="card-body d-flex flex-wrap justify-content-between align-items-center">
        <div>
            <div class="text-muted small">Active check-in code</div>
            <strong class="h4 mb-0">{{ $meeting->check_in_code }}</strong>
        </div>
        <div class="text-muted small">Expires: {{ $meeting->code_expires_at }}</div>
    </div>
</div>
@endif

<div class="row g-4">
    <div class="col-lg-8">
        <div class="card mb-4">
            <div class="card-header"><strong>Agenda</strong></div>
            <div class="card-body"><p class="mb-0">{{ $meeting->agenda }}</p></div>
        </div>

        @if($isLeader)
        <div class="card mb-4">
            <div class="card-header"><strong>Meeting Minutes</strong></div>
            <div class="card-body">
                <form method="POST" action="{{ route('meetings.minutes', $meeting->id) }}">
                    @csrf
                    @method('PUT')
                    <div class="mb-3">
                        <textarea name="minutes" class="form-control" rows="5" required>{{ old('minutes', $meeting->minutes) }}</textarea>
                    </div>
                    <div class="mb-3">
                        <label for="ends_at" class="form-label">Ended at</label>
                        <input id="ends_at" type="datetime-local" name="ends_at" class="form-control"
                               value="{{ old('ends_at', $meeting->ends_at) }}">
                    </div>
                    <button class="btn btn-primary" type="submit">Save Minutes</button>
                </form>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <strong>Action Items</strong>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('meetings.actionItems.store', $meeting->id) }}" class="row g-2 mb-3">
                    @csrf
                    <div class="col-md-5">
                        <input name="item_description" class="form-control" placeholder="Action item" required maxlength="1000">
                    </div>
                    <div class="col-md-3">
                        <select name="assignee_id" class="form-select">
                            <option value="">Unassigned</option>
                            @foreach($teamMembers as $member)
                                <option value="{{ $member->id }}">{{ $member->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <input type="date" name="due_date" class="form-control">
                    </div>
                    <div class="col-md-2">
                        <button class="btn btn-primary w-100" type="submit">Add</button>
                    </div>
                </form>

                @forelse($meeting->actionItems as $item)
                    <div class="border rounded p-3 mb-2 d-flex justify-content-between align-items-center">
                        <div>
                            <strong>{{ $item->item_description }}</strong>
                            <div class="small text-muted">
                                {{ $item->assignee ? $item->assignee->name : 'Unassigned' }}
                                @if($item->due_date) &bull; Due {{ $item->due_date }} @endif
                            </div>
                        </div>
                        @if($item->converted_task_id)
                            <span class="badge bg-success">Task #{{ $item->converted_task_id }}</span>
                        @else
                            <form method="POST" action="{{ route('meetings.actionItems.convert', [$meeting->id, $item->id]) }}">
                                @csrf
                                <button class="btn btn-sm btn-outline-success" type="submit">Convert to Task</button>
                            </form>
                        @endif
                    </div>
                @empty
                    <p class="text-muted mb-0">No action items recorded.</p>
                @endforelse
            </div>
        </div>
        @endif
    </div>

    <div class="col-lg-4">
        @if($isMember && !$alreadyCheckedIn)
        <div class="card mb-4">
            <div class="card-header"><strong>Check In</strong></div>
            <div class="card-body">
                <form method="POST" action="{{ route('meetings.checkIn', $meeting->id) }}">
                    @csrf
                    <div class="mb-3">
                        <label for="check_in_code" class="form-label">Rotating check-in code</label>
                        <input id="check_in_code" name="check_in_code" class="form-control text-uppercase" maxlength="32" required>
                    </div>
                    <button class="btn btn-success w-100" type="submit">Record Attendance</button>
                </form>
            </div>
        </div>
        @elseif($alreadyCheckedIn)
        <div class="alert alert-success">Your attendance is recorded.</div>
        @endif

        <div class="card">
            <div class="card-header"><strong>Attendance</strong></div>
            <ul class="list-group list-group-flush">
                @foreach($teamMembers as $member)
                    @php
                        $attendance = $meeting->attendances->firstWhere('user_id', $member->id);
                    @endphp
                    <li class="list-group-item d-flex justify-content-between">
                        <span>{{ $member->name }}</span>
                        @if($attendance)
                            <span class="badge bg-success">Present</span>
                        @else
                            <span class="badge bg-secondary">Not checked in</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</div>
@endsection
