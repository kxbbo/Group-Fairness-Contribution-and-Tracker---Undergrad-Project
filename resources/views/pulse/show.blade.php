
@extends('layouts.app')

@section('title', 'Team Pulse - F5 | FairShare')

@section('content')

<div class="d-flex justify-content-between align-items-start mb-4">
    <div>
        <p class="text-muted small mb-1">
            <a href="{{ route('pulse.teams') }}">Teams</a>
            / {{ $team->name }}
        </p>

        <h1 class="h2 mb-1">{{ $team->name }} - Team Pulse</h1>

        <p class="text-muted mb-0">
            Course: {{ $team->course->code ?? 'N/A' }}
            &middot; Leader:
            <strong>{{ $team->leader->name ?? 'Unassigned' }}</strong>
            &middot; {{ $team->members->count() }} members
        </p>
    </div>

    <a href="{{ route('tasks.index', $team->id) }}"
       class="btn btn-outline-dark">
        Open Task Board &rarr;
    </a>
</div>

<!-- Weighted Progress -->

<div class="card shadow-sm border-0 bg-white mb-4">
    <div class="card-body p-4">

        <div class="d-flex justify-content-between mb-1">
            <strong>Weighted Progress</strong>

            <span>
                <strong>{{ $progressPercent }}%</strong>
                ({{ $doneWeight }} of {{ $totalWeight }} points done)
            </span>
        </div>

        <div class="progress mb-3" style="height: 14px;">
            <div class="progress-bar bg-success"
                 role="progressbar"
                 style="width: {{ $progressPercent }}%">
            </div>
        </div>

        <div class="row text-center">

            <div class="col-4">
                <div class="h4 mb-0">{{ $taskCount }}</div>
                <small class="text-muted">Total tasks</small>
            </div>

            <div class="col-4">
                <div class="h4 mb-0 text-success">{{ $doneCount }}</div>
                <small class="text-muted">Done</small>
            </div>

            <div class="col-4">
                <div class="h4 mb-0 text-danger">{{ $overdueCount }}</div>
                <small class="text-muted">Overdue</small>
            </div>

        </div>
    </div>
</div>

<div class="row g-4 mb-4">

    <!-- Workload per Member -->

    <div class="col-lg-7">
        <div class="card shadow-sm border-0 bg-white h-100">
            <div class="card-body p-4">

                <h2 class="h5 mb-3">Workload per Member</h2>

                @forelse($workload as $row)

                    <div class="mb-3">

                        <div class="d-flex justify-content-between small">
                            <span>
                                <strong>{{ $row['name'] }}</strong>
                                ({{ $row['tasks'] }} tasks,
                                {{ $row['points'] }} pts)
                            </span>

                            <span>{{ $row['share'] }}%</span>
                        </div>

                        <div class="progress" style="height: 10px;">
                            <div class="progress-bar bg-primary"
                                 role="progressbar"
                                 style="width: {{ $row['share'] }}%">
                            </div>
                        </div>

                    </div>

                @empty

                    <p class="text-muted mb-0">
                        This team has no members yet.
                    </p>

                @endforelse

                <p class="text-muted small mb-0">
                    Share = member's task weight / total task weight of the team.
                </p>

            </div>
        </div>
    </div>

    <!-- Upcoming Milestones -->

    <div class="col-lg-5">
        <div class="card shadow-sm border-0 bg-white h-100">
            <div class="card-body p-4">

                <h2 class="h5 mb-3">Upcoming Milestones</h2>

                @forelse($milestones as $m)

                    <div class="d-flex justify-content-between border-bottom py-2">

                        <div>
                            <strong>{{ $m['title'] }}</strong>
                            <br>
                            <small class="text-muted">{{ $m['date'] }}</small>
                        </div>

                        <span class="badge bg-warning text-dark align-self-center">
                            {{ $m['days_left'] }} days left
                        </span>

                    </div>

                @empty

                    <p class="text-muted mb-0">
                        No upcoming milestones.
                    </p>

                @endforelse

            </div>
        </div>
    </div>

</div>

<!-- Recent Activity Feed -->

<div class="card shadow-sm border-0 bg-white">
    <div class="card-body p-4">

        <h2 class="h5 mb-3">Recent Activity (latest 20)</h2>

        @forelse($events as $e)

            <div class="d-flex justify-content-between border-bottom py-2">

                <span>
                    <span class="badge bg-secondary me-2">
                        {{ $e['type'] }}
                    </span>

                    {{ $e['text'] }}
                </span>

                <small class="text-muted">
                    {{ date('d M, h:i A', $e['time']) }}
                </small>

            </div>

        @empty

            <p class="text-muted mb-0">No activity yet.</p>

        @endforelse

    </div>
</div>

@endsection
