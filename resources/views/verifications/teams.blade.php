@extends('layouts.app')

@section('title', 'Select Team — Peer-Verified Completion F7 | FairShare')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h2 mb-1">F7: Peer-Verified Completion</h1>
        <p class="text-muted mb-0">Select a team to review attached evidence, verify completed tasks, or return work for revisions.</p>
    </div>
    <a href="{{ route('home') }}" class="btn btn-outline-secondary">&larr; Back to Home</a>
</div>

<div class="row g-4">
    @forelse($teams as $team)
        @php
            $pendingReviewCount = $team->tasks->where('status', \App\Models\Task::STATUS_IN_REVIEW)->count();
            $verifiedTasks = $team->tasks->filter(fn ($t) => $t->isVerified());
            $totalWeight = $team->tasks->sum('difficulty_weight');
            $verifiedWeight = $verifiedTasks->sum('difficulty_weight');
            $pct = $totalWeight > 0 ? round(($verifiedWeight / $totalWeight) * 100, 1) : 0;
        @endphp
        <div class="col-md-6 col-lg-4">
            <div class="card h-100 shadow-sm border-0 bg-white">
                <div class="card-body p-4 d-flex flex-column">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <span class="badge bg-success">{{ $team->course->code ?? 'Course' }}</span>
                        @if($pendingReviewCount > 0)
                            <span class="badge bg-warning text-dark">{{ $pendingReviewCount }} Awaiting Review</span>
                        @else
                            <span class="badge bg-light text-dark border">0 Awaiting Review</span>
                        @endif
                    </div>
                    <h3 class="h4 card-title text-dark mb-1">{{ $team->name }}</h3>
                    <p class="text-muted small mb-3">
                        Leader: <strong>{{ $team->leader->name ?? 'Unassigned' }}</strong> &bull;
                        {{ $team->members->count() }} members
                    </p>

                    <div class="mb-3">
                        <div class="d-flex justify-content-between small text-muted mb-1">
                            <span>Verified Fairness Weight</span>
                            <span><strong>{{ $pct }}%</strong> ({{ $verifiedWeight }}/{{ $totalWeight }} pts)</span>
                        </div>
                        <div class="progress" style="height: 8px;">
                            <div class="progress-bar bg-success" role="progressbar" style="width: {{ $pct }}%"></div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between text-muted small mb-4">
                        <span>Verified Tasks: <strong>{{ $verifiedTasks->count() }}</strong></span>
                        <span>In Review: <strong>{{ $pendingReviewCount }}</strong></span>
                    </div>

                    <div class="mt-auto">
                        <a href="{{ route('verifications.index', $team->id) }}" class="btn btn-primary w-100">
                            Open Verification Queue &rarr;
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
