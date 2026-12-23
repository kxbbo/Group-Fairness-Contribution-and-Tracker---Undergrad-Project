@extends('layouts.app')

@section('title', 'F15: Last-Minute Rush Detector')

@section('content')
<div class="mb-4">
    <h1 class="h3 mb-1">F15: Last-Minute Rush Detector</h1>
    <p class="text-muted mb-0">Review verified task work completed near each milestone deadline.</p>
</div>

<div class="row g-3">
    @forelse($teams as $team)
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-body">
                    <h2 class="h5">{{ $team->name }}</h2>
                    <p class="text-muted">{{ $team->course->code ?? 'Course' }}</p>
                    <a class="btn btn-primary" href="{{ route('rush.show', $team->id) }}">View Rush Timeline</a>
                </div>
            </div>
        </div>
    @empty
        <div class="col-12"><div class="alert alert-info">No milestone analytics are available for your teams.</div></div>
    @endforelse
</div>
@endsection
