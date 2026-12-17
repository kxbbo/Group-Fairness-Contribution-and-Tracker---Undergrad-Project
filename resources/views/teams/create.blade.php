@extends('layouts.app')

@section('title', 'New Team — F2 | FairShare')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h2 mb-1">New Team</h1>
        <p class="text-muted mb-0">An invite code is generated automatically.</p>
    </div>
    <a href="{{ route('teams.index') }}" class="btn btn-outline-secondary">&larr; All Teams</a>
</div>

<form method="POST" action="{{ route('teams.store') }}" class="card card-body shadow-sm border-0" style="max-width: 560px;">
    @csrf
    <div class="mb-3">
        <label class="form-label">Course</label>
        <select name="course_id" class="form-select" required>
            @foreach($courses as $course)
                <option value="{{ $course->id }}" {{ (int) old('course_id') === $course->id ? 'selected' : '' }}>
                    {{ $course->code }} &mdash; {{ $course->title }} (team size {{ $course->team_size_min }}-{{ $course->team_size_max }})
                </option>
            @endforeach
        </select>
    </div>
    <div class="mb-3">
        <label class="form-label">Team name</label>
        <input type="text" name="name" class="form-control" value="{{ old('name') }}" placeholder="Team Beta" required>
    </div>
    <button type="submit" class="btn btn-primary">Create team</button>
</form>
@endsection
