@extends('layouts.app')

@section('title', 'Log New Time | FairShare')

@section('content')
<div class="mb-4">
    <h1 class="h2 mb-1">Log New Time</h1>
    <p class="text-muted mb-0">Record time spent on one of your assigned tasks.</p>
</div>

<div class="card shadow-sm">
    <div class="card-header bg-white">
        <h2 class="h5 mb-0">Time Log Details</h2>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ url('time-logs') }}">
            @csrf

            <div class="mb-3">
                <label for="start_time" class="form-label">Start Time</label>
                <input
                    type="datetime-local"
                    id="start_time"
                    name="start_time"
                    value="{{ old('start_time') }}"
                    class="form-control @error('start_time') is-invalid @enderror"
                    required
                >
                @error('start_time')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div class="mb-3">
                <label for="end_time" class="form-label">End Time</label>
                <input
                    type="datetime-local"
                    id="end_time"
                    name="end_time"
                    value="{{ old('end_time') }}"
                    class="form-control @error('end_time') is-invalid @enderror"
                    required
                >
                @error('end_time')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div class="mb-3">
                <label for="task_id" class="form-label">Task</label>
                <select
                    id="task_id"
                    name="task_id"
                    class="form-select @error('task_id') is-invalid @enderror"
                    required
                >
                    <option value="">Select an assigned task</option>
                    @foreach ($tasks as $task)
                        <option value="{{ $task->id }}" @selected(old('task_id') == $task->id)>
                            {{ $task->title }}
                        </option>
                    @endforeach
                </select>
                @error('task_id')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div class="mb-4">
                <label for="description" class="form-label">Description</label>
                <textarea
                    id="description"
                    name="description"
                    rows="4"
                    class="form-control @error('description') is-invalid @enderror"
                >{{ old('description') }}</textarea>
                @error('description')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div class="d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-primary">Save Time Log</button>
                <a href="{{ url('time-logs') }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>
@endsection
