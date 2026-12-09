@extends('layouts.app')

@section('title', 'Team Pulse - F5 | FairShare')

@section('content')

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h2 mb-1">F5: Team Pulse Dashboard</h1>
        <p class="text-muted mb-0">
            Pick a team to see its progress, workload and recent activity.
        </p>
    </div>

    <a href="{{ route('home') }}" class="btn btn-outline-secondary">
        &larr; Back to Home
    </a>
</div>

<div class="row g-4">

    @forelse($teams as $team)

        <div class="col-md-6 col-lg-4">
            <div class="card h-100 shadow-sm border-0 bg-white">
                <div class="card-body p-4">

                    <span class="badge bg-success mb-2">
                        {{ $team->course->code ?? 'Course' }}
                    </span>

                    <h3 class="h4">{{ $team->name }}</h3>

                    <p class="text-muted small">
                        Leader:
                        <strong>
                            {{ $team->leader->name ?? 'Unassigned' }}
                        </strong>

                        &middot; {{ $team->members->count() }} members
                    </p>

                    <a href="{{ route('pulse.show', $team->id) }}"
                       class="btn btn-primary w-100">
                        Open Pulse &rarr;
                    </a>

                </div>
            </div>
        </div>

    @empty

        <div class="col-12">
            <div class="card p-5 text-center text-muted">
                No teams found.
            </div>
        </div>

    @endforelse

</div>

@endsection