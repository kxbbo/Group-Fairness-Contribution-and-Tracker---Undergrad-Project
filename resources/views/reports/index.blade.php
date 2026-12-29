@extends('layouts.app')

@section('title', 'F20: Grade-Adjustment Suggestions & Reports — FairShare')

@section('content')
<div class="row align-items-center mb-4">
    <div class="col-md-7">
        <h1 class="h2 mb-1">Grade-Adjustment Suggestions &amp; Report Exports</h1>
        <p class="text-muted mb-0">
            <strong>Feature 20 (Member 4):</strong> Converts F18 fairness scores into suggested individual contribution multipliers (<code>0.70x–1.15x</code>) with mandatory written reasons for overrides, plus CSV and PDF downloads.
        </p>
    </div>
    <div class="col-md-5 text-md-end mt-3 mt-md-0 d-flex flex-wrap justify-content-md-end gap-2">
        <a href="{{ route('fairness.index') }}" class="btn btn-outline-dark btn-sm">&larr; F18 Fairness</a>
        <a href="{{ route('concerns.index') }}" class="btn btn-outline-warning btn-sm">F19: Confidential Concerns</a>
        @if($isInstructor && $selectedTeam)
            <form action="{{ route('reports.generate') }}" method="POST" class="d-inline">
                @csrf
                <input type="hidden" name="team_id" value="{{ $selectedTeam->id }}">
                <button type="submit" class="btn btn-primary btn-sm">
                    &#8635; Refresh Suggestions
                </button>
            </form>
        @endif
    </div>
</div>

@if($teams->isEmpty())
    <div class="alert alert-warning">
        No teams are available for your account ({{ $activeUser->name }}).
    </div>
@else
    <div class="card shadow-sm mb-4">
        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
            <form action="{{ route('reports.index') }}" method="GET" class="d-flex align-items-center gap-2">
                <label for="reportTeamSelect" class="form-label mb-0 fw-bold text-nowrap">Active Team:</label>
                <select id="reportTeamSelect" name="team_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    @foreach($teams as $t)
                        <option value="{{ $t->id }}" {{ $selectedTeam && (int)$selectedTeam->id === (int)$t->id ? 'selected' : '' }}>
                            {{ $t->name }} ({{ $t->course->code ?? 'Course #' . $t->course_id }})
                        </option>
                    @endforeach
                </select>
            </form>

            @if($selectedTeam)
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <a href="{{ route('reports.exportCsv', ['team_id' => $selectedTeam->id]) }}" class="btn btn-outline-success btn-sm">
                        &#128196; Export CSV
                    </a>
                    <a href="{{ route('reports.exportPdf', ['team_id' => $selectedTeam->id]) }}" class="btn btn-outline-danger btn-sm">
                        &#128196; Export PDF
                    </a>
                </div>
            @endif
        </div>
    </div>

    @if(!$isInstructor)
        <div class="alert alert-info small mb-4">
            <strong>Student Privacy View:</strong> You can view and download your own fairness score breakdown and suggested grade factor. Teammates' individual grade overrides remain private to the instructor. Need to raise an issue? <a href="{{ route('concerns.index') }}" class="fw-bold">Submit a confidential concern</a>.
        </div>
    @endif

    <div class="card shadow-sm">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <strong>{{ $selectedTeam->name }} &mdash; Fairness &amp; Contribution Grade Factors</strong>
            <small class="text-muted">Overriding Final Factor requires a written justification</small>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th>Member</th>
                            <th>F18 Fairness Score</th>
                            <th>Suggested Factor</th>
                            <th>Final Factor</th>
                            <th>Status / Justification</th>
                            @if($isInstructor)
                                <th style="min-width: 310px;">Accept or Override Decision</th>
                            @endif
                            <th class="text-end">Individual Export</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($reportRows as $row)
                            @php
                                $f = $row['fairness'];
                                $s = $row['suggestion'];
                                $u = $f['user'];
                            @endphp
                            <tr>
                                <td>
                                    <strong>{{ $u->name ?? ('User #' . $f['user_id']) }}</strong>
                                    <div class="small text-muted">{{ $u->email ?? '' }}</div>
                                </td>
                                <td>
                                    <span class="fs-5 fw-bold text-primary">{{ number_format((float)$f['total_fairness_score'], 2) }}</span><small class="text-muted">/100</small>
                                    <div class="small text-muted">
                                        T:{{ number_format((float)$f['task_score'], 0) }} | P:{{ number_format((float)$f['peer_score'], 0) }} | H:{{ number_format((float)$f['hours_score'], 0) }} | E:{{ number_format((float)$f['evidence_score'], 0) }} | A:{{ number_format((float)$f['attendance_score'], 0) }}
                                    </div>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border fs-6">{{ number_format((float)$s->suggested_factor, 2) }}x</span>
                                </td>
                                <td>
                                    <span class="badge bg-{{ $s->is_overridden ? 'warning text-dark' : 'success' }} fs-6">
                                        {{ number_format((float)$s->final_factor, 2) }}x
                                    </span>
                                </td>
                                <td>
                                    @if($s->is_overridden)
                                        <span class="badge bg-warning text-dark">Overridden</span>
                                        <div class="small text-muted mt-1">{{ $s->override_reason }}</div>
                                    @else
                                        <span class="badge bg-success">Accepted Suggestion</span>
                                    @endif
                                </td>
                                @if($isInstructor)
                                    <td>
                                        <form action="{{ route('reports.updateGrade', $s->id) }}" method="POST" class="row g-1 align-items-center">
                                            @csrf
                                            <div class="col-4">
                                                <input type="number" name="final_factor" step="0.01" min="0" max="1.50" value="{{ number_format((float)$s->final_factor, 2, '.', '') }}" class="form-control form-control-sm" required>
                                            </div>
                                            <div class="col-5">
                                                <input type="text" name="override_reason" value="{{ $s->override_reason ?? '' }}" placeholder="Reason if overriding..." class="form-control form-control-sm">
                                            </div>
                                            <div class="col-3">
                                                <button type="submit" class="btn btn-sm btn-outline-primary w-100">Save</button>
                                            </div>
                                        </form>
                                    </td>
                                @endif
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('reports.exportCsv', ['team_id' => $selectedTeam->id, 'user_id' => $f['user_id']]) }}" class="btn btn-outline-success btn-sm py-0">CSV</a>
                                    <a href="{{ route('reports.exportPdf', ['team_id' => $selectedTeam->id, 'user_id' => $f['user_id']]) }}" class="btn btn-outline-danger btn-sm py-0">PDF</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $isInstructor ? 7 : 6 }}" class="text-center text-muted py-4">No grade report rows available yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endif
@endsection
