@extends('layouts.app')

@section('title', 'Select Team — Contribution Splits F9 | FairShare')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h2 mb-1">F9: Shared-Task Contribution Split</h1>
        <p class="text-muted mb-0">
            Declare percentage splits on joint tasks, confirm teammate shares, and review flagged mismatches.
            &bull; Current Actor: <strong>{{ $activeUser->name ?? 'Nobody' }}</strong> ({{ ucfirst($activeUser->role ?? 'student') }})
        </p>
    </div>
    <a href="{{ route('home') }}" class="btn btn-outline-secondary">&larr; Back to Home</a>
</div>

@if(count($disputedTasks) > 0)
    <div class="alert alert-danger shadow-sm mb-4" role="alert">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
            <h2 class="h5 fw-bold mb-0">Instructor &amp; Leader Oversight: Disputed Contribution Splits ({{ count($disputedTasks) }})</h2>
            <span class="badge bg-dark">Disputed Splits Visible to Instructor &amp; Leader</span>
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-bordered bg-white mb-0 align-middle small">
                <thead class="table-light">
                    <tr>
                        <th>Team</th>
                        <th>Task</th>
                        <th>Declared Split</th>
                        <th>Dispute Note</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($disputedTasks as $item)
                        @php
                            $dTeam = $item['team'];
                            $dTask = $item['task'];
                            $note = $disputeNotes[(int) $dTask->id] ?? null;
                            $spIdx = 0;
                            $spCount = $dTask->contributionSplits->count();
                        @endphp
                        <tr>
                            <td><strong>{{ $dTeam->name }}</strong></td>
                            <td>
                                <strong>{{ $dTask->title }}</strong>
                                <span class="badge badge-weight-{{ $dTask->difficulty_weight }} ms-1">★ {{ $dTask->difficulty_weight }}</span>
                            </td>
                            <td>
                                @foreach($dTask->contributionSplits as $sp)
                                    {{ $sp->user->name ?? ('User #' . $sp->user_id) }}:
                                    <strong>{{ number_format((float) $sp->declared_percent, 0) }}%</strong>
                                    ({{ ucfirst($sp->status) }})@if(++$spIdx < $spCount), @endif
                                @endforeach
                            </td>
                            <td>
                                @if($note)
                                    <strong>{{ $note['user_name'] }}:</strong> {{ $note['reason'] }}
                                @else
                                    <span class="text-muted">Mismatch flagged by participant</span>
                                @endif
                            </td>
                            <td class="text-end">
                                <a href="{{ route('splits.index', $dTeam->id) }}" class="btn btn-sm btn-outline-danger">
                                    Review &rarr;
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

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
                        @if($item['can_review_disputes'] && $item['disputed_count'] > 0)
                            <span class="badge bg-danger">{{ $item['disputed_count'] }} Disputed</span>
                        @elseif($item['pending_count'] > 0)
                            <span class="badge bg-warning text-dark">{{ $item['pending_count'] }} Pending</span>
                        @elseif($item['confirmed_count'] > 0)
                            <span class="badge bg-success">{{ $item['confirmed_count'] }} Confirmed</span>
                        @else
                            <span class="badge bg-light text-dark border">No Joint Splits</span>
                        @endif
                    </div>

                    <h3 class="h4 card-title text-dark mb-1">{{ $team->name }}</h3>
                    <p class="text-muted small mb-3">
                        Leader: <strong>{{ $team->leader->name ?? 'Unassigned' }}</strong> &bull;
                        {{ $team->members->count() }} members
                    </p>

                    <div class="d-flex justify-content-between text-muted small mb-4">
                        <span>Joint Tasks: <strong>{{ $item['joint_count'] }}</strong></span>
                        <span>Confirmed: <strong class="text-success">{{ $item['confirmed_count'] }}</strong></span>
                        <span>Pending: <strong>{{ $item['pending_count'] }}</strong></span>
                    </div>

                    <div class="mt-auto">
                        <a href="{{ route('splits.index', $team->id) }}" class="btn btn-primary w-100">
                            Open Contribution Splits &rarr;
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
