@extends('layouts.app')

@section('title', $team->name . ' — Workload Balance Advisor F8 | FairShare')

@section('content')
<!-- Header & Rules -->
<div class="card bg-white shadow-sm border-0 mb-4">
    <div class="card-body p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-1 small">
                        <li class="breadcrumb-item"><a href="{{ route('workload.teams') }}">Workload Advisor</a></li>
                        <li class="breadcrumb-item active" aria-current="page">{{ $team->name }}</li>
                    </ol>
                </nav>
                <h1 class="h2 mb-1 fw-bold">{{ $team->name }} &mdash; Workload Balance Advisor (F8)</h1>
                <p class="text-muted small mb-0">
                    Course: <strong>{{ $team->course->code ?? 'CSE470' }}</strong> &bull;
                    Leader: <strong>{{ $team->leader->name ?? 'Unassigned' }}</strong> &bull;
                    Current Actor: <strong>{{ $activeUser->name ?? 'Nobody' }}</strong> ({{ ucfirst($activeUser->role ?? 'student') }})
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('tasks.index', $team->id) }}" class="btn btn-outline-primary">
                    &larr; Kanban Board (F6)
                </a>
                <a href="{{ route('pulse.show', $team->id) }}" class="btn btn-outline-success">
                    Team Pulse (F5)
                </a>
            </div>
        </div>

        <div class="alert alert-light border mt-3 mb-0 small">
            <strong>F8 Acceptance Rules:</strong>
            <span class="ms-2">&bull; <strong>Equal Share Baseline:</strong> {{ $report['equal_share'] }}% per member.</span>
            <span class="ms-2">&bull; <strong>Carrying the team (Hero):</strong> Share &gt; Equal + {{ $report['hero_threshold'] }}% (&gt; {{ $report['hero_cutoff'] }}%).</span>
            <span class="ms-2">&bull; <strong>Low contribution (Free-rider risk):</strong> Share &lt; Equal &minus; {{ $report['low_threshold'] }}% (&lt; {{ $report['low_cutoff'] }}%).</span>
            <span class="ms-2">&bull; <strong>Visibility:</strong> Warnings shown to Team Leader &amp; Instructor.</span>
        </div>
    </div>
</div>

<!-- Leader / Instructor Imbalance Warning Banner -->
@if($canViewWarnings)
    @if($report['has_imbalance'])
        <div class="alert alert-danger shadow-sm mb-4" role="alert">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                <div>
                    <h2 class="h5 fw-bold mb-1">Workload Imbalance Warning</h2>
                    <p class="small mb-2">
                        One or more members deviate by more than the configured threshold from the equal share ({{ $report['equal_share'] }}%).
                    </p>
                </div>
                <span class="badge bg-dark">Leader &amp; Instructor Alert</span>
            </div>
            <ul class="mb-0 small">
                @foreach($report['flagged_members'] as $flagged)
                    <li class="mb-1">
                        <strong>{{ $flagged['name'] }}</strong>:
                        @if($flagged['flag'] === \App\Services\WorkloadBalanceService::FLAG_HERO)
                            <span class="badge bg-danger">Carrying the team (Hero)</span>
                        @else
                            <span class="badge bg-warning text-dark">Low contribution (Free-rider risk)</span>
                        @endif
                        &mdash; <strong>{{ $flagged['share'] }}%</strong> of total weight
                        ({{ $flagged['points'] }} / {{ $report['total_weight'] }} pts,
                        {{ $flagged['deviation'] >= 0 ? '+' : '' }}{{ $flagged['deviation'] }}% vs equal share)
                    </li>
                @endforeach
            </ul>
        </div>
    @elseif($report['total_weight'] > 0)
        <div class="alert alert-success shadow-sm mb-4" role="alert">
            <strong>Workload Balanced:</strong> All team members are within +{{ $report['hero_threshold'] }}% / &minus;{{ $report['low_threshold'] }}% of the {{ $report['equal_share'] }}% equal share.
        </div>
    @else
        <div class="alert alert-info shadow-sm mb-4" role="alert">
            <strong>No Tasks Yet:</strong> Add weighted tasks on the Kanban board to evaluate workload balance.
        </div>
    @endif
@else
    <div class="alert alert-light border small mb-4">
        Imbalance warnings and threshold controls are visible only to the <strong>Team Leader</strong> and <strong>Course Instructor</strong>. Switch Actor in the top navbar to view warnings as leader or instructor.
    </div>
@endif

<div class="row g-4">
    <!-- Workload Share Breakdown Table -->
    <div class="{{ $canViewWarnings ? 'col-lg-8' : 'col-12' }}">
        <div class="card bg-white shadow-sm border-0 h-100">
            <div class="card-header bg-white border-bottom py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h2 class="h5 mb-0 fw-bold">Member Task Weight Distribution</h2>
                    <small class="text-muted">Recalculated automatically from current team tasks</small>
                </div>
                <div class="d-flex flex-wrap gap-2 small">
                    <span class="badge bg-light text-dark border">Total Weight: <strong>{{ $report['total_weight'] }} pts</strong></span>
                    <span class="badge bg-light text-dark border">Equal Share: <strong>{{ $report['equal_share'] }}%</strong></span>
                    @if($report['unassigned_weight'] > 0)
                        <span class="badge bg-secondary">Unassigned: {{ $report['unassigned_weight'] }} pts</span>
                    @endif
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle small">
                        <thead class="table-light">
                            <tr>
                                <th>Member</th>
                                <th class="text-center">Tasks</th>
                                <th class="text-center">Weight</th>
                                <th style="min-width: 170px;">Share of Total Weight</th>
                                <th class="text-end">Deviation</th>
                                <th class="text-end">Advisor Flag</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($report['members'] as $row)
                                @php
                                    $barClass = 'bg-primary';
                                    if ($canViewWarnings) {
                                        if ($row['flag'] === \App\Services\WorkloadBalanceService::FLAG_HERO) {
                                            $barClass = 'bg-danger';
                                        } elseif ($row['flag'] === \App\Services\WorkloadBalanceService::FLAG_LOW) {
                                            $barClass = 'bg-warning';
                                        }
                                    }
                                @endphp
                                <tr>
                                    <td>
                                        <strong>{{ $row['name'] }}</strong>
                                        @if($row['is_leader'])
                                            <span class="badge bg-dark ms-1">Leader</span>
                                        @endif
                                    </td>
                                    <td class="text-center">{{ $row['tasks_count'] }}</td>
                                    <td class="text-center">
                                        <span class="badge bg-light text-dark border">{{ $row['points'] }} pts</span>
                                    </td>
                                    <td>
                                        <div class="d-flex justify-content-between mb-1">
                                            <span class="fw-bold">{{ $row['share'] }}%</span>
                                            <span class="text-muted">vs {{ $report['equal_share'] }}%</span>
                                        </div>
                                        <div class="progress" style="height: 8px;">
                                            <div class="progress-bar {{ $barClass }}" role="progressbar" style="width: {{ min(100, $row['share']) }}%"></div>
                                        </div>
                                    </td>
                                    <td class="text-end fw-bold">
                                        {{ $row['deviation'] >= 0 ? '+' : '' }}{{ $row['deviation'] }}%
                                    </td>
                                    <td class="text-end">
                                        @if($canViewWarnings)
                                            @if($row['flag'] === \App\Services\WorkloadBalanceService::FLAG_HERO)
                                                <span class="badge bg-danger">Carrying the team (Hero)</span>
                                            @elseif($row['flag'] === \App\Services\WorkloadBalanceService::FLAG_LOW)
                                                <span class="badge bg-warning text-dark">Low contribution (Free-rider risk)</span>
                                            @else
                                                <span class="badge bg-success">Balanced</span>
                                            @endif
                                        @else
                                            <span class="text-muted">Leader / Instructor only</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center py-4 text-muted">
                                        No members found in this team.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Configurable Thresholds Panel (Leader & Instructor Only) -->
    @if($canViewWarnings)
        <div class="col-lg-4">
            <div class="card bg-white shadow-sm border-0 h-100">
                <div class="card-header bg-white border-bottom py-3">
                    <h2 class="h5 mb-0 fw-bold">Configurable Thresholds</h2>
                    <small class="text-muted">Allowed deviation from equal share ({{ $report['equal_share'] }}%)</small>
                </div>
                <div class="card-body p-4">
                    <form method="POST" action="{{ route('workload.thresholds', $team->id) }}">
                        @csrf
                        <div class="mb-3">
                            <label for="hero_threshold" class="form-label fw-bold small">
                                &ldquo;Carrying the team&rdquo; (Hero) threshold (%)
                            </label>
                            <input
                                type="number"
                                class="form-control"
                                id="hero_threshold"
                                name="hero_threshold"
                                min="1"
                                max="50"
                                step="1"
                                value="{{ $report['hero_threshold'] }}"
                                required
                            >
                            <div class="form-text small">
                                Flags when member share &gt; <strong>{{ $report['hero_cutoff'] }}%</strong>
                                ({{ $report['equal_share'] }}% + {{ $report['hero_threshold'] }}%).
                            </div>
                        </div>

                        <div class="mb-4">
                            <label for="low_threshold" class="form-label fw-bold small">
                                &ldquo;Low contribution&rdquo; (Free-rider risk) threshold (%)
                            </label>
                            <input
                                type="number"
                                class="form-control"
                                id="low_threshold"
                                name="low_threshold"
                                min="1"
                                max="50"
                                step="1"
                                value="{{ $report['low_threshold'] }}"
                                required
                            >
                            <div class="form-text small">
                                Flags when member share &lt; <strong>{{ $report['low_cutoff'] }}%</strong>
                                ({{ $report['equal_share'] }}% &minus; {{ $report['low_threshold'] }}%).
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary w-100">
                            Save Thresholds
                        </button>
                    </form>
                </div>
            </div>
        </div>
    @endif
</div>
@endsection
