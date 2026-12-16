@extends('layouts.app')

@section('title', 'Select Team — Handover Credit Log F10 | FairShare')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h2 mb-1">F10: Handover Credit Log</h1>
        <p class="text-muted mb-0">
            Reassign tasks with recorded completion percentages and immutable handover notes.
            &bull; Current Actor: <strong>{{ $activeUser->name ?? 'Nobody' }}</strong> ({{ ucfirst($activeUser->role ?? 'student') }})
        </p>
    </div>
    <a href="{{ route('home') }}" class="btn btn-outline-secondary">&larr; Back to Home</a>
</div>

<div class="row g-4">
    @forelse($teamSummaries as $item)
        @php
            $team = $item['team'];
        @endphp
        <div class="col-md-6 col-lg-4">
            <div class="card h-100 shadow-sm border-0 bg-white">
                <div class="card-body p-4 d-flex flex-column">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <span class="badge bg-success">{{ $team->course->code ?? 'Course' }}</span>
                        @if($item['handover_count'] > 0)
                            <span class="badge bg-primary">{{ $item['handover_count'] }} Handover(s)</span>
                        @else
                            <span class="badge bg-light text-dark border">No Handovers Yet</span>
                        @endif
                    </div>

                    <h3 class="h4 card-title text-dark mb-1">{{ $team->name }}</h3>
                    <p class="text-muted small mb-3">
                        Leader: <strong>{{ $team->leader->name ?? 'Unassigned' }}</strong> &bull;
                        {{ $team->members->count() }} members
                    </p>

                    <div class="d-flex justify-content-between text-muted small mb-4">
                        <span>Reassignable: <strong>{{ $item['reassignable_count'] }}</strong></span>
                        <span>Handed-over Tasks: <strong>{{ $item['handed_over_tasks_count'] }}</strong></span>
                        <span>Records: <strong>{{ $item['handover_count'] }}</strong></span>
                    </div>

                    <div class="mt-auto">
                        <a href="{{ route('handovers.index', $team->id) }}" class="btn btn-primary w-100">
                            Open Handover Credit Log &rarr;
                        </a>
                    </div>
                </div>
            </div>
        </div>
    @empty
        <div class="col-12">
            <div class="card p-5 text-center text-muted">
                <p>No teams found in the database. Please seed the database using <code>fairshare_seed.sql</code>.</p>
            </div>
        </div>
    @endforelse
</div>
@endsection
