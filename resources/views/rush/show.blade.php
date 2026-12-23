@extends('layouts.app')

@section('title', 'F15 Rush Timeline - ' . $team->name)

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <a href="{{ route('rush.teams') }}" class="btn btn-outline-secondary btn-sm">&larr; Teams</a>
        <h1 class="h3 mt-3 mb-1">{{ $team->name }} Rush Timeline</h1>
        <p class="text-muted mb-0">Rushing means more than 50% of verified task weight was completed in the final 20% of the milestone interval.</p>
    </div>
    <a class="btn btn-outline-primary" href="{{ route('analytics.show', $team->id) }}">F14: Contribution Analytics</a>
</div>

@forelse($reports as $report)
    <div class="card mb-4">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <strong>{{ $report['milestone']->title }}</strong>
            @if(!$report['error'])
                <span class="badge bg-secondary">Team average rush-window share: {{ $report['average_rush_share'] ?? 'N/A' }}%</span>
            @endif
        </div>
        <div class="card-body">
            @if($report['error'])
                <div class="alert alert-warning mb-0">{{ $report['error'] }}</div>
            @else
                <p class="small text-muted">
                    Measurement period: {{ $report['period_start']->format('M j, Y') }} to {{ $report['deadline']->format('M j, Y') }}.
                    Final 20% begins {{ $report['rush_start']->format('M j, Y g:i A') }}.
                </p>

                @if($report['members'])
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Member</th>
                                    <th>Verified weight</th>
                                    <th>Weight in final 20%</th>
                                    <th>Rush-window share</th>
                                    <th>Classification</th>
                                    <th>Evidence uploads</th>
                                    <th>Approved hours</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($report['members'] as $member)
                                    <tr>
                                        <td>{{ $member['name'] }}</td>
                                        <td>{{ number_format($member['total_weight'], 2) }}</td>
                                        <td>{{ number_format($member['rush_weight'], 2) }}</td>
                                        <td>{{ $member['rush_share'] === null ? '—' : number_format($member['rush_share'], 1) . '%' }}</td>
                                        <td>
                                            @if($member['status'] === 'rushing')
                                                <span class="badge bg-danger">Rushing</span>
                                            @elseif($member['status'] === 'steady')
                                                <span class="badge bg-success">Steady</span>
                                            @else
                                                <span class="badge bg-secondary">Insufficient verified work</span>
                                            @endif
                                        </td>
                                        <td>{{ $member['evidence_count'] }} total ({{ $member['rush_evidence_count'] }} in final 20%)</td>
                                        <td>{{ number_format($member['approved_hours'], 1) }} h total ({{ number_format($member['rush_hours'], 1) }} h in final 20%)</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if($canViewAllMembers)
                        <canvas id="rush-chart-{{ $report['milestone']->id }}" height="90"
                                data-labels="{{ json_encode(array_column($report['members'], 'name')) }}"
                                data-values="{{ json_encode(array_column($report['members'], 'rush_share')) }}"
                                aria-label="{{ $report['milestone']->title }} rush timeline" role="img"></canvas>
                    @endif
                @else
                    <p class="text-muted mb-0">No active member data is available.</p>
                @endif
            @endif
        </div>
    </div>
@empty
    <div class="alert alert-info">No milestones are configured for this team’s course.</div>
@endforelse

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<script>
    document.querySelectorAll('canvas[id^="rush-chart-"]').forEach((canvas) => {
        const labels = JSON.parse(canvas.dataset.labels);
        const values = JSON.parse(canvas.dataset.values);
        new Chart(canvas, {
            type: 'bar',
            data: {
                labels,
                datasets: [
                    {
                        label: 'Verified work in final 20%',
                        data: values,
                        backgroundColor: '#b46432'
                    },
                    {
                        type: 'line',
                        label: 'Rushing threshold (50%)',
                        data: labels.map(() => 50),
                        borderColor: '#8e4150',
                        pointRadius: 0
                    }
                ]
            },
            options: {
                responsive: true,
                scales: { y: { beginAtZero: true, max: 100, ticks: { callback: (value) => `${value}%` } } }
            }
        });
    });
</script>
@endsection
