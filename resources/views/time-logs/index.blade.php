@extends('layouts.app')

@section('title', 'Time Logs | FairShare')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="h2 mb-1">Time Logs</h1>
        <p class="text-muted mb-0">Review logged time and approval status.</p>
    </div>
    <a href="{{ url('time-logs/create') }}" class="btn btn-primary">Log New Time</a>
</div>

@if (session('success'))
    <div class="alert alert-success" role="alert">{{ session('success') }}</div>
@endif

<div class="card shadow-sm">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th scope="col">Date/Time</th>
                        <th scope="col">Task Name</th>
                        <th scope="col">Duration</th>
                        <th scope="col">Evidence Status</th>
                        <th scope="col">Approval Status</th>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($timeLogs as $timeLog)
                        <tr>
                            <td>
                                <div>{{ $timeLog->start_time->format('M j, Y') }}</div>
                                <small class="text-muted">
                                    {{ $timeLog->start_time->format('g:i A') }} –
                                    {{ $timeLog->end_time->format('M j, Y g:i A') }}
                                </small>
                            </td>
                            <td>{{ $timeLog->task?->title ?? 'No task linked' }}</td>
                            <td>
                                {{ intdiv($timeLog->duration_minutes, 60) }}h
                                {{ $timeLog->duration_minutes % 60 }}m
                            </td>
                            <td>
                                @if ($timeLog->has_evidence)
                                    <span class="text-success fw-bold" role="img" aria-label="Evidence attached">&#10003;</span>
                                @else
                                    <span class="text-danger fw-bold" role="img" aria-label="No evidence">&#10007;</span>
                                @endif
                            </td>
                            <td>
                                @switch($timeLog->status)
                                    @case('pending')
                                        <span class="badge text-bg-warning">Pending</span>
                                        @break
                                    @case('approved')
                                        <span class="badge text-bg-success">Approved</span>
                                        @break
                                    @case('rejected')
                                        <span class="badge text-bg-danger">Rejected</span>
                                        @break
                                    @default
                                        <span class="badge text-bg-secondary">{{ ucfirst($timeLog->status) }}</span>
                                @endswitch
                            </td>
                            <td>
                                @if ($timeLog->status === 'pending' && $timeLog->task?->team?->leader_id == auth()->id())
                                    <form method="POST" action="{{ url('time-logs/' . $timeLog->id . '/approve') }}">
                                        @csrf
                                        @method('POST')
                                        <button type="submit" class="btn btn-sm btn-outline-success">
                                            Approve
                                        </button>
                                    </form>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">
                                No time logs found.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
