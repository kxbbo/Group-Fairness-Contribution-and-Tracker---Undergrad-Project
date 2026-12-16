@extends('layouts.app')

@section('title', 'Select Team — Workload Balance Advisor F8 | FairShare')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h2 mb-1">F8: Workload Balance Advisor</h1>
        <p class="text-muted mb-0">Select a team to inspect task weight distribution and imbalance warnings.</p>
    </div>
    <a href="{{ route('home') }}" class="btn btn-outline-secondary">&larr; Back to Home</a>
</div>

<div class="row g-4">
    @forelse($teamSummaries as $item)
        @php
            $team = $item['team'];
            $report = $item['report'];
            $canViewWarnings = $item['can_view_warnings'];
            $flaggedCount = count($report['flagged_members']);
        @endphp
        <div class="col-md-6 col-lg-4">
            <div class="card h-100 shadow-sm border-0 bg-white">
                <div class="card-body p-4 d-flex flex-column">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <span class="badge bg-success">{{ $team->course->code ?? 'Course' }}</span>
                        @if($canViewWarnings)
                            @if($report['has_imbalance'])
                                <span class="badge bg-danger">Imbalance Warning ({{ $flaggedCount }})</span>
                            @elseif($report['total_weight'] > 0)
                                <span class="badge bg-success">Balanced</span>
                            @else
                                <span class="badge bg-light text-dark border">No Tasks</span>
                            @endif
                        @else
                            <span class="badge bg-light text-dark border">{{ $report['member_count'] }} members</span>
                        @endif
                    </div>

                    <h3 class="h4 card-title text-dark mb-1">{{ $team->name }}</h3>
                    <p class="text-muted small mb-3">
                        Leader: <strong>{{ $team->leader->name ?? 'Unassigned' }}</strong> &bull;
                        {{ $report['member_count'] }} members
                    </p>

                    <div class="d-flex justify-content-between text-muted small mb-4">
                        <span>Total Weight: <strong>{{ $report['total_weight'] }} pts</strong></span>
                        <span>Equal Share: <strong>{{ $report['equal_share'] }}%</strong></span>
                    </div>

                    <div class="mt-auto">
                        <a href="{{ route('workload.index', $team->id) }}" class="btn btn-primary w-100">
                            Open Workload Advisor &rarr;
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
