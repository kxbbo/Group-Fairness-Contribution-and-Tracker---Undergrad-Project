@extends('layouts.app')

@section('title', 'F14 Analytics - ' . $team->name)

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <a href="{{ route('analytics.teams') }}" class="btn btn-outline-secondary btn-sm">&larr; Teams</a>
        <h1 class="h3 mt-3 mb-1">{{ $team->name }} Contribution Analytics</h1>
        <p class="text-muted mb-0">Verified work, approved time, meeting attendance, and evidence activity.</p>
    </div>
    <a class="btn btn-outline-primary" href="{{ route('rush.show', $team->id) }}">F15: Rush Detector</a>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" action="{{ route('analytics.show', $team->id) }}" class="row g-3 align-items-end">
            <div class="col-sm-4">
                <label for="from" class="form-label">From date</label>
                <input id="from" name="from" type="date" class="form-control" value="{{ request('from') }}">
            </div>
            <div class="col-sm-4">
                <label for="to" class="form-label">To date</label>
                <input id="to" name="to" type="date" class="form-control" value="{{ request('to') }}">
            </div>
            <div class="col-sm-4 d-flex gap-2">
                <button class="btn btn-primary" type="submit">Apply Dates</button>
                <a class="btn btn-outline-secondary" href="{{ route('analytics.show', $team->id) }}">Clear</a>
            </div>
        </form>
        <p class="small text-muted mt-3 mb-0">
            Task share uses peer-verified task weight, including confirmed task splits and handover credits.
            Hours include approved logs; attendance rate is based on meetings scheduled in the selected range.
        </p>
    </div>
</div>

@if($visibleMembers)
    @php
        $charts = [
            ['key' => 'task_share', 'title' => 'Verified Task Share', 'suffix' => '%'],
            ['key' => 'hours', 'title' => 'Approved Hours', 'suffix' => ' h'],
            ['key' => 'attendance_rate', 'title' => 'Meeting Attendance Rate', 'suffix' => '%'],
            ['key' => 'activity_count', 'title' => 'Contribution Activity', 'suffix' => ' events'],
        ];
    @endphp
    <div class="row g-4 mb-4">
        @foreach($charts as $chart)
            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header"><strong>{{ $chart['title'] }}</strong></div>
                    <div class="card-body">
                        <canvas id="chart-{{ $chart['key'] }}" height="150"
                                data-members="{{ json_encode($visibleMembers) }}"
                                data-average="{{ $report['averages'][$chart['key']] }}"
                                data-metric="{{ $chart['key'] }}"
                                data-suffix="{{ $chart['suffix'] }}"
                                aria-label="{{ $chart['title'] }}" role="img"></canvas>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="card">
        <div class="card-header"><strong>Metric Details</strong></div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Member</th>
                        <th>Verified task share</th>
                        <th>Verified weight</th>
                        <th>Approved hours</th>
                        <th>Attendance</th>
                        <th>Evidence uploads</th>
                        <th>Activity events</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($visibleMembers as $member)
                        <tr>
                            <td>{{ $member['name'] }}</td>
                            <td>{{ number_format($member['task_share'], 1) }}%</td>
                            <td>{{ number_format($member['verified_weight'], 2) }}</td>
                            <td>{{ number_format($member['hours'], 1) }} h</td>
                            <td>{{ $member['attendance_count'] }}/{{ $report['meeting_count'] }} ({{ number_format($member['attendance_rate'], 1) }}%)</td>
                            <td>{{ $member['evidence_count'] }}</td>
                            <td>{{ $member['activity_count'] }}</td>
                        </tr>
                    @endforeach
                    <tr class="table-light fw-semibold">
                        <td>Team average</td>
                        <td>{{ number_format($report['averages']['task_share'], 1) }}%</td>
                        <td>&mdash;</td>
                        <td>{{ number_format($report['averages']['hours'], 1) }} h</td>
                        <td>{{ number_format($report['averages']['attendance_rate'], 1) }}%</td>
                        <td>&mdash;</td>
                        <td>{{ number_format($report['averages']['activity_count'], 1) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
@else
    <div class="alert alert-info">No active member record was found for this analytics view.</div>
@endif

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<script>
    document.querySelectorAll('canvas[id^="chart-"]').forEach((canvas) => {
        const members = JSON.parse(canvas.dataset.members);
        const metric = canvas.dataset.metric;
        const suffix = canvas.dataset.suffix;
        const average = Number(canvas.dataset.average);
        new Chart(canvas, {
            type: 'bar',
            data: {
                labels: members.map((member) => member.name),
                datasets: [
                    {
                        label: 'Member',
                        data: members.map((member) => member[metric]),
                        backgroundColor: '#4f7d54'
                    },
                    {
                        type: 'line',
                        label: 'Team average',
                        data: members.map(() => average),
                        borderColor: '#b46432',
                        backgroundColor: '#b46432',
                        pointRadius: 4
                    }
                ]
            },
            options: {
                responsive: true,
                scales: { y: { beginAtZero: true } },
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: (context) => `${context.dataset.label}: ${context.parsed.y}${suffix}`
                        }
                    }
                }
            }
        });
    });
</script>
@endsection
