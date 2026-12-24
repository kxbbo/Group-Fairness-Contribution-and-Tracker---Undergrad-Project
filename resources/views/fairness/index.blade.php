@extends('layouts.app')

@section('title', 'F18: Explainable Fairness Breakdown & Simulator — FairShare')

@section('content')
<div class="row align-items-center mb-4">
    <div class="col-md-7">
        <h1 class="h2 mb-1">Fairness Score Breakdown &amp; What-If Simulator</h1>
        <p class="text-muted mb-0">
            <strong>Feature 18 (Member 4):</strong> Explainable multi-factor fairness scoring combining verified tasks (F6–F10), AI-filtered peer ratings (F16–F17), approved hours &amp; plausibility checks (F12), evidence integrity (F11), and attendance (F13).
        </p>
    </div>
    <div class="col-md-5 text-md-end mt-3 mt-md-0 d-flex flex-wrap justify-content-md-end gap-2 align-items-center">
        <a href="{{ route('evaluations.index') }}" class="btn btn-outline-dark btn-sm">
            &larr; F16/F17 Peer Evaluations
        </a>
        @if($selectedTeam)
            <form action="{{ route('fairness.seedDemo') }}" method="POST" class="d-inline">
                @csrf
                <input type="hidden" name="team_id" value="{{ $selectedTeam->id }}">
                <button type="submit" class="btn btn-outline-primary btn-sm" title="Populate varied demo tasks, splits, handovers, evidence, time logs, meetings &amp; F17 ratings for simulation testing">
                    &#9889; Load Simulation Demo Data
                </button>
            </form>
            <form action="{{ route('fairness.recalculate') }}" method="POST" class="d-inline">
                @csrf
                <input type="hidden" name="team_id" value="{{ $selectedTeam->id }}">
                <button type="submit" class="btn btn-success btn-sm" title="Recompute and store latest fairness_scores snapshot in database">
                    &#8635; Recalculate &amp; Save Scores
                </button>
            </form>
        @endif
    </div>
</div>

@if($isSimulation)
    <div class="alert alert-warning border-warning d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4" role="alert">
        <div>
            <strong>&#9888; What-If Simulation Preview Active:</strong>
            Showing hypothetical scores using temporary weights
            (<code>Tasks {{ $activeWeights['tasks'] }}% / Peer {{ $activeWeights['peer_rating'] }}% / Hours {{ $activeWeights['hours'] }}% / Evidence {{ $activeWeights['evidence'] }}% / Attendance {{ $activeWeights['attendance'] }}%</code>).
            <strong>Stored <code>fairness_scores</code> and course settings were NOT modified.</strong>
        </div>
        <a href="{{ route('fairness.index', ['team_id' => $selectedTeam?->id]) }}" class="btn btn-sm btn-outline-dark">
            Exit Simulation &amp; View Stored Baseline
        </a>
    </div>
@endif

@if($teams->isEmpty())
    <div class="alert alert-warning">
        No teams are available for your current user profile ({{ $activeUser->name }}). Create or join a team in <a href="{{ route('teams.index') }}">F2 Teams</a> first.
    </div>
@else
    <!-- Team Switcher & KPI Header -->
    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <div class="row align-items-center g-3">
                <div class="col-md-5">
                    <form action="{{ route('fairness.index') }}" method="GET" class="d-flex align-items-center gap-2">
                        <label for="teamSelector" class="form-label mb-0 fw-bold text-nowrap">Active Team:</label>
                        <select id="teamSelector" name="team_id" class="form-select form-select-sm" onchange="this.form.submit()">
                            @foreach($teams as $t)
                                <option value="{{ $t->id }}" {{ $selectedTeam && (int)$selectedTeam->id === (int)$t->id ? 'selected' : '' }}>
                                    {{ $t->name }} ({{ $t->course->code ?? 'Course #' . $t->course_id }})
                                </option>
                            @endforeach
                        </select>
                    </form>
                </div>
                <div class="col-md-7">
                    <div class="d-flex flex-wrap justify-content-md-end gap-3 small">
                        <div class="px-3 py-2 bg-light rounded border">
                            <span class="text-muted d-block">Team Average</span>
                            <strong class="fs-5 text-primary" id="kpiTeamAverage">{{ number_format($teamAverage, 2) }}</strong><span class="text-muted">/100</span>
                        </div>
                        <div class="px-3 py-2 bg-light rounded border">
                            <span class="text-muted d-block">Course Baseline Formula</span>
                            <strong>
                                {{ $baselineWeights['tasks'] }}/{{ $baselineWeights['peer_rating'] }}/{{ $baselineWeights['hours'] }}/{{ $baselineWeights['evidence'] }}/{{ $baselineWeights['attendance'] }}
                            </strong>
                        </div>
                        <div class="px-3 py-2 bg-light rounded border">
                            <span class="text-muted d-block">Members Ranked</span>
                            <strong class="fs-5">{{ count($rows) }}</strong>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ========================================================== -->
    <!-- WHAT-IF FORMULA SIMULATOR (Non-Destructive Preview)        -->
    <!-- ========================================================== -->
    <div class="card shadow-sm border-primary mb-4">
        <div class="card-header bg-primary text-white d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <strong>What-If Formula Weight Simulator</strong>
                <span class="badge bg-light text-primary ms-2">Live Preview &bull; Zero DB Mutation</span>
            </div>
            <div class="d-flex flex-wrap gap-1">
                <button type="button" class="btn btn-sm btn-outline-light preset-btn" data-weights="30,30,15,15,10">Balanced (30/30/15/15/10)</button>
                <button type="button" class="btn btn-sm btn-outline-light preset-btn" data-weights="45,15,15,20,5">Build-Heavy (45/15/15/20/5)</button>
                <button type="button" class="btn btn-sm btn-outline-light preset-btn" data-weights="20,45,15,10,10">Peer-Heavy (20/45/15/10/10)</button>
            </div>
        </div>
        <div class="card-body">
            <form id="whatIfForm" action="{{ route('fairness.simulate') }}" method="POST">
                @csrf
                <input type="hidden" name="team_id" value="{{ $selectedTeam?->id }}">

                <div class="row g-3 align-items-end">
                    @php
                        $weightMeta = [
                            'tasks' => ['label' => 'Verified Tasks (F6–F10)', 'color' => 'success'],
                            'peer_rating' => ['label' => 'Peer Rating (F16–F17)', 'color' => 'warning'],
                            'hours' => ['label' => 'Approved Hours (F12)', 'color' => 'info'],
                            'evidence' => ['label' => 'Evidence Vault (F11)', 'color' => 'primary'],
                            'attendance' => ['label' => 'Meetings (F13)', 'color' => 'secondary'],
                        ];
                    @endphp
                    @foreach($weightMeta as $wKey => $meta)
                        <div class="col-md-4 col-lg">
                            <label for="input_{{ $wKey }}" class="form-label small fw-bold mb-1">
                                {{ $meta['label'] }} (%)
                            </label>
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <input type="range" class="form-range weight-slider" id="slider_{{ $wKey }}" data-target="input_{{ $wKey }}" min="0" max="100" step="1" value="{{ (int) $activeWeights[$wKey] }}">
                                <input type="number" name="w_{{ $wKey }}" id="input_{{ $wKey }}" class="form-control form-control-sm weight-input text-center" style="width: 72px;" min="0" max="100" step="1" value="{{ (int) $activeWeights[$wKey] }}" required>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="d-flex flex-wrap justify-content-between align-items-center mt-3 pt-3 border-top gap-2">
                    <div>
                        <span class="me-2">Formula Weight Total:</span>
                        <span id="weightTotalBadge" class="badge bg-success fs-6">100%</span>
                        <small id="weightStatusText" class="text-muted ms-2">Sliders update member totals &amp; charts live without touching saved DB scores.</small>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" id="btnSimulateServer" class="btn btn-primary btn-sm">
                            Run Server What-If Simulation (No Save)
                        </button>
                        @if($isInstructor)
                            <button type="submit" id="btnApplyWeights" formaction="{{ route('fairness.applyWeights') }}" class="btn btn-outline-danger btn-sm" onclick="return confirm('Commit these weights permanently to the course and recalculate stored fairness scores?');">
                                Save Weights to Course (Instructor)
                            </button>
                        @endif
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- ========================================================== -->
    <!-- MEMBER FAIRNESS SCORES & EXPLAINABLE BREAKDOWN TABLE       -->
    <!-- ========================================================== -->
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <strong class="fs-5">Explainable Fairness Breakdown &mdash; {{ $selectedTeam->name }}</strong>
                <span class="text-muted small ms-2">(0–100 normalized per factor, weighted by active formula)</span>
            </div>
            <div class="small text-muted">
                All components normalized vs. team benchmark &bull; Peer scores auto-adjusted by F17 Integrity Flags
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="fairnessBreakdownTable">
                    <thead class="table-light small">
                        <tr>
                            <th>Rank / Member</th>
                            <th style="min-width: 190px;">Weighted Composition</th>
                            <th>Tasks ({{ $activeWeights['tasks'] }}%)</th>
                            <th>Peer Rating ({{ $activeWeights['peer_rating'] }}%)</th>
                            <th>Hours ({{ $activeWeights['hours'] }}%)</th>
                            <th>Evidence ({{ $activeWeights['evidence'] }}%)</th>
                            <th>Attendance ({{ $activeWeights['attendance'] }}%)</th>
                            <th>Plausibility Penalty</th>
                            <th class="text-end">Total Fairness Score</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $idx => $row)
                            @php
                                $rm = $row['components_breakdown']['raw_metrics'] ?? [];
                                $wc = $row['components_breakdown']['weighted_contributions'] ?? [];
                                $u = $row['user'];
                            @endphp
                            <tr data-user-id="{{ $row['user_id'] }}"
                                data-task="{{ $row['task_score'] }}"
                                data-peer="{{ $row['peer_score'] }}"
                                data-hours="{{ $row['hours_score'] }}"
                                data-evidence="{{ $row['evidence_score'] }}"
                                data-attendance="{{ $row['attendance_score'] }}"
                                data-deduction="{{ $row['plausibility_deduction'] }}"
                                data-baseline="{{ $row['baseline_total_score'] }}">
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="badge bg-dark rounded-pill">#{{ $idx + 1 }}</span>
                                        <div>
                                            <strong>{{ $u->name ?? ('User #' . $row['user_id']) }}</strong>
                                            @if($selectedTeam && (int)$selectedTeam->leader_id === (int)$row['user_id'])
                                                <span class="badge bg-warning text-dark ms-1">Leader</span>
                                            @endif
                                            @if((int)$activeUser->id === (int)$row['user_id'])
                                                <span class="badge bg-info text-dark ms-1">You</span>
                                            @endif
                                            <div class="small text-muted">{{ $u->role_title ?? ucfirst($u->role ?? 'student') }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="progress mb-1" style="height: 16px;">
                                        <div class="progress-bar bg-success sim-bar-tasks" style="width: {{ min(100, $wc['tasks'] ?? 0) }}%" title="Tasks"></div>
                                        <div class="progress-bar bg-warning sim-bar-peer" style="width: {{ min(100, $wc['peer_rating'] ?? 0) }}%" title="Peer"></div>
                                        <div class="progress-bar bg-info sim-bar-hours" style="width: {{ min(100, $wc['hours'] ?? 0) }}%" title="Hours"></div>
                                        <div class="progress-bar bg-primary sim-bar-evidence" style="width: {{ min(100, $wc['evidence'] ?? 0) }}%" title="Evidence"></div>
                                        <div class="progress-bar bg-secondary sim-bar-attendance" style="width: {{ min(100, $wc['attendance'] ?? 0) }}%" title="Attendance"></div>
                                    </div>
                                    <small class="text-muted">Stacked contribution points (out of 100)</small>
                                </td>
                                <td>
                                    <strong>{{ number_format($row['task_score'], 1) }}</strong>
                                    <span class="text-muted small sim-w-tasks">(+{{ number_format($wc['tasks'] ?? 0, 1) }})</span>
                                    <div class="small text-muted">
                                        Verified wt: {{ number_format($rm['verified_task_weight'] ?? 0, 1) }}
                                        @if(($rm['unverified_task_weight'] ?? 0) > 0)
                                            <br><span class="text-warning">Pending: {{ number_format($rm['unverified_task_weight'], 1) }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <strong>{{ number_format($row['peer_score'], 1) }}</strong>
                                    <span class="text-muted small sim-w-peer">(+{{ number_format($wc['peer_rating'] ?? 0, 1) }})</span>
                                    <div class="small text-muted">
                                        @if(($rm['ratings_received_count'] ?? 0) > 0)
                                            {{ number_format($rm['adjusted_peer_mean_5'] ?? 0, 2) }}/5 avg
                                            @if(($rm['flagged_ratings_count'] ?? 0) > 0)
                                                <br><span class="badge bg-warning text-dark">F17 filtered ({{ number_format($rm['raw_peer_mean_5'] ?? 0, 2) }} raw)</span>
                                            @endif
                                        @else
                                            No ratings yet
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <strong>{{ number_format($row['hours_score'], 1) }}</strong>
                                    <span class="text-muted small sim-w-hours">(+{{ number_format($wc['hours'] ?? 0, 1) }})</span>
                                    <div class="small text-muted">{{ number_format($rm['approved_hours'] ?? 0, 1) }}h approved</div>
                                </td>
                                <td>
                                    <strong>{{ number_format($row['evidence_score'], 1) }}</strong>
                                    <span class="text-muted small sim-w-evidence">(+{{ number_format($wc['evidence'] ?? 0, 1) }})</span>
                                    <div class="small text-muted">
                                        {{ $rm['valid_evidence_count'] ?? 0 }} valid
                                        @if(($rm['altered_evidence_count'] ?? 0) > 0)
                                            <span class="text-danger">({{ $rm['altered_evidence_count'] }} altered)</span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <strong>{{ number_format($row['attendance_score'], 1) }}</strong>
                                    <span class="text-muted small sim-w-attendance">(+{{ number_format($wc['attendance'] ?? 0, 1) }})</span>
                                    <div class="small text-muted">{{ $rm['meetings_attended'] ?? 0 }}/{{ $rm['total_meetings'] ?? 0 }} meetings</div>
                                </td>
                                <td>
                                    @if($row['plausibility_deduction'] > 0)
                                        <span class="badge bg-danger">-{{ number_format($row['plausibility_deduction'], 1) }} pts</span>
                                        <div class="small text-danger">{{ $rm['plausibility_flagged_logs'] ?? 0 }} flagged log(s)</div>
                                    @else
                                        <span class="text-success small">&#10003; 0.0</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <span class="fs-4 fw-bold text-{{ $row['total_fairness_score'] >= 70 ? 'success' : ($row['total_fairness_score'] >= 45 ? 'primary' : 'danger') }} sim-total">
                                        {{ number_format($row['total_fairness_score'], 2) }}
                                    </span>
                                    <div class="small text-muted sim-delta-wrap">
                                        @if($isSimulation && abs($row['simulation_delta']) >= 0.01)
                                            <span class="badge bg-{{ $row['simulation_delta'] > 0 ? 'success' : 'warning text-dark' }}">
                                                {{ $row['simulation_delta'] > 0 ? '+' : '' }}{{ number_format($row['simulation_delta'], 2) }} vs stored
                                            </span>
                                        @else
                                            Stored baseline
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="text-center text-muted py-4">No active team members found for fairness scoring.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ========================================================== -->
    <!-- CHART.JS VISUALIZATIONS                                    -->
    <!-- ========================================================== -->
    @if(!empty($rows))
        <div class="row g-4 mb-4">
            <div class="col-lg-7">
                <div class="card shadow-sm h-100">
                    <div class="card-header bg-white py-2">
                        <strong>Member Fairness Composition vs. Team Average</strong>
                    </div>
                    <div class="card-body">
                        <canvas id="fairnessStackChart" height="140"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="card shadow-sm h-100">
                    <div class="card-header bg-white py-2">
                        <strong>F17 Integrity Effect: Raw vs. Filtered Peer Score (/100)</strong>
                    </div>
                    <div class="card-body">
                        <canvas id="peerComparisonChart" height="185"></canvas>
                    </div>
                </div>
            </div>
        </div>
    @endif
@endif

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const initialChartData = {!! json_encode($chartData) !!};
    let stackChart = null;
    let peerChart = null;

    if (typeof Chart !== 'undefined' && initialChartData.labels && initialChartData.labels.length > 0) {
        const ctx1 = document.getElementById('fairnessStackChart');
        if (ctx1) {
            stackChart = new Chart(ctx1, {
                type: 'bar',
                data: {
                    labels: initialChartData.labels,
                    datasets: [
                        { label: 'Verified Tasks', data: initialChartData.tasks, backgroundColor: '#198754', stack: 'fairness' },
                        { label: 'Peer Rating (F17 Adjusted)', data: initialChartData.peer, backgroundColor: '#ffc107', stack: 'fairness' },
                        { label: 'Approved Hours', data: initialChartData.hours, backgroundColor: '#0dcaf0', stack: 'fairness' },
                        { label: 'Evidence Vault', data: initialChartData.evidence, backgroundColor: '#0d6efd', stack: 'fairness' },
                        { label: 'Meeting Attendance', data: initialChartData.attendance, backgroundColor: '#6c757d', stack: 'fairness' }
                    ]
                },
                options: {
                    responsive: true,
                    scales: {
                        x: { stacked: true },
                        y: { stacked: true, beginAtZero: true, max: 100 }
                    },
                    plugins: {
                        tooltip: {
                            callbacks: {
                                footer: function (items) {
                                    const sum = items.reduce((acc, it) => acc + (it.parsed.y || 0), 0);
                                    return 'Weighted Gross: ' + sum.toFixed(2) + ' pts';
                                }
                            }
                        }
                    }
                }
            });
        }

        const ctx2 = document.getElementById('peerComparisonChart');
        if (ctx2) {
            peerChart = new Chart(ctx2, {
                type: 'bar',
                data: {
                    labels: initialChartData.labels,
                    datasets: [
                        { label: 'Raw Peer Score (/100)', data: initialChartData.rawPeer, backgroundColor: 'rgba(108, 117, 125, 0.55)' },
                        { label: 'F17 Adjusted Peer Score (/100)', data: initialChartData.adjustedPeer, backgroundColor: '#0d6efd' }
                    ]
                },
                options: {
                    responsive: true,
                    scales: {
                        y: { beginAtZero: true, max: 100 }
                    }
                }
            });
        }
    }

    // Interactive What-If Sliders & Live Table/Chart Preview
    const keys = ['tasks', 'peer_rating', 'hours', 'evidence', 'attendance'];
    const totalBadge = document.getElementById('weightTotalBadge');
    const statusText = document.getElementById('weightStatusText');
    const btnSimulate = document.getElementById('btnSimulateServer');
    const btnApply = document.getElementById('btnApplyWeights');

    function getWeights() {
        const w = {};
        let sum = 0;
        keys.forEach(function (k) {
            const inp = document.getElementById('input_' + k);
            const val = inp ? (parseFloat(inp.value) || 0) : 0;
            w[k] = Math.max(0, Math.min(100, val));
            sum += w[k];
        });
        return { weights: w, sum: Math.round(sum * 100) / 100 };
    }

    function updateLiveSimulation() {
        const res = getWeights();
        const w = res.weights;
        const valid = Math.abs(res.sum - 100) < 0.05;

        if (totalBadge) {
            totalBadge.textContent = res.sum + '%';
            totalBadge.className = 'badge fs-6 bg-' + (valid ? 'success' : 'danger');
        }
        if (statusText) {
            statusText.textContent = valid
                ? 'Valid 100% formula — preview updated live without altering saved DB rows.'
                : 'Weights must total exactly 100% (currently ' + res.sum + '%).';
        }
        if (btnSimulate) btnSimulate.disabled = !valid;
        if (btnApply) btnApply.disabled = !valid;

        if (!valid) return;

        const rows = document.querySelectorAll('#fairnessBreakdownTable tbody tr[data-user-id]');
        const newTasks = [], newPeer = [], newHours = [], newEvidence = [], newAttend = [];
        let teamTotal = 0;

        rows.forEach(function (tr) {
            const ts = parseFloat(tr.dataset.task) || 0;
            const ps = parseFloat(tr.dataset.peer) || 0;
            const hs = parseFloat(tr.dataset.hours) || 0;
            const es = parseFloat(tr.dataset.evidence) || 0;
            const as = parseFloat(tr.dataset.attendance) || 0;
            const ded = parseFloat(tr.dataset.deduction) || 0;
            const base = parseFloat(tr.dataset.baseline) || 0;

            const wt = +(ts * w.tasks / 100).toFixed(2);
            const wp = +(ps * w.peer_rating / 100).toFixed(2);
            const wh = +(hs * w.hours / 100).toFixed(2);
            const we = +(es * w.evidence / 100).toFixed(2);
            const wa = +(as * w.attendance / 100).toFixed(2);

            const total = Math.max(0, Math.min(100, +(wt + wp + wh + we + wa - ded).toFixed(2)));
            const delta = +(total - base).toFixed(2);
            teamTotal += total;

            newTasks.push(wt);
            newPeer.push(wp);
            newHours.push(wh);
            newEvidence.push(we);
            newAttend.push(wa);

            const setText = function (sel, txt) {
                const el = tr.querySelector(sel);
                if (el) el.textContent = txt;
            };
            const setWidth = function (sel, val) {
                const el = tr.querySelector(sel);
                if (el) el.style.width = Math.min(100, val) + '%';
            };

            setText('.sim-w-tasks', '(+' + wt.toFixed(1) + ')');
            setText('.sim-w-peer', '(+' + wp.toFixed(1) + ')');
            setText('.sim-w-hours', '(+' + wh.toFixed(1) + ')');
            setText('.sim-w-evidence', '(+' + we.toFixed(1) + ')');
            setText('.sim-w-attendance', '(+' + wa.toFixed(1) + ')');

            setWidth('.sim-bar-tasks', wt);
            setWidth('.sim-bar-peer', wp);
            setWidth('.sim-bar-hours', wh);
            setWidth('.sim-bar-evidence', we);
            setWidth('.sim-bar-attendance', wa);

            const totEl = tr.querySelector('.sim-total');
            if (totEl) {
                totEl.textContent = total.toFixed(2);
                totEl.className = 'fs-4 fw-bold sim-total text-' + (total >= 70 ? 'success' : (total >= 45 ? 'primary' : 'danger'));
            }

            const deltaWrap = tr.querySelector('.sim-delta-wrap');
            if (deltaWrap) {
                if (Math.abs(delta) >= 0.01) {
                    const sign = delta > 0 ? '+' : '';
                    const cls = delta > 0 ? 'bg-success' : 'bg-warning text-dark';
                    deltaWrap.innerHTML = '<span class="badge ' + cls + '">' + sign + delta.toFixed(2) + ' vs stored</span>';
                } else {
                    deltaWrap.textContent = 'Matches stored';
                }
            }
        });

        const avgEl = document.getElementById('kpiTeamAverage');
        if (avgEl && rows.length > 0) {
            avgEl.textContent = (teamTotal / rows.length).toFixed(2);
        }

        if (stackChart) {
            stackChart.data.datasets[0].data = newTasks;
            stackChart.data.datasets[1].data = newPeer;
            stackChart.data.datasets[2].data = newHours;
            stackChart.data.datasets[3].data = newEvidence;
            stackChart.data.datasets[4].data = newAttend;
            stackChart.update('none');
        }
    }

    document.querySelectorAll('.weight-slider').forEach(function (slider) {
        slider.addEventListener('input', function () {
            const target = document.getElementById(slider.dataset.target);
            if (target) target.value = slider.value;
            updateLiveSimulation();
        });
    });

    document.querySelectorAll('.weight-input').forEach(function (input) {
        input.addEventListener('input', function () {
            const sliderId = input.id.replace('input_', 'slider_');
            const slider = document.getElementById(sliderId);
            if (slider) slider.value = input.value;
            updateLiveSimulation();
        });
    });

    document.querySelectorAll('.preset-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const parts = (btn.dataset.weights || '').split(',');
            if (parts.length !== 5) return;
            keys.forEach(function (k, idx) {
                const inp = document.getElementById('input_' + k);
                const sld = document.getElementById('slider_' + k);
                if (inp) inp.value = parts[idx];
                if (sld) sld.value = parts[idx];
            });
            updateLiveSimulation();
        });
    });
});
</script>
@endsection
