@extends('layouts.app')

@section('title', 'Create Meeting')

@section('content')
<div class="mb-4">
    <a href="{{ route('meetings.index', $team->id) }}" class="btn btn-outline-secondary btn-sm">&larr; Back to Meetings</a>
</div>

<div class="card">
    <div class="card-header"><h1 class="h5 mb-0">Create Meeting - {{ $team->name }}</h1></div>
    <div class="card-body">
        <form method="POST" action="{{ route('meetings.store', $team->id) }}">
            @csrf
            <div class="mb-3">
                <label for="title" class="form-label">Meeting title</label>
                <input id="title" name="title" class="form-control" value="{{ old('title') }}" required maxlength="255">
            </div>
            <div class="mb-3">
                <label for="agenda" class="form-label">Agenda</label>
                <textarea id="agenda" name="agenda" class="form-control" rows="4" required>{{ old('agenda') }}</textarea>
            </div>
            <div class="mb-3">
                <label for="starts_at" class="form-label">Starts at</label>
                <input id="starts_at" type="datetime-local" name="starts_at" class="form-control" value="{{ old('starts_at') }}" required>
            </div>
            <button class="btn btn-primary" type="submit">Create Meeting</button>
        </form>
    </div>
</div>
@endsection
