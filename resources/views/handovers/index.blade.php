@extends('layouts.app')

@section('title', $team->name . ' — Handover Credit Log F10 | FairShare')

@section('content')
<!-- Header & F10 Rules -->
<div class="card bg-white shadow-sm border-0 mb-4">
    <div class="card-body p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-1 small">
                        <li class="breadcrumb-item"><a href="{{ route('handovers.teams') }}">Handover Log</a></li>
                        <li class="breadcrumb-item active" aria-current="page">{{ $team->name }}</li>
                    </ol>
                </nav>
                <h1 class="h2 mb-1 fw-bold">{{ $team->name }} &mdash; Handover Credit Log (F10)</h1>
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
                <a href="{{ route('verifications.index', $team->id) }}" class="btn btn-outline-success">
                    Peer Verification (F7)
                </a>
                <a href="{{ route('workload.index', $team->id) }}" class="btn btn-outline-warning text-dark">
                    Workload Advisor (F8)
                </a>
                <a href="{{ route('splits.index', $team->id) }}" class="btn btn-outline-info text-dark">
                    Task Splits (F9)
                </a>
            </div>
        </div>

        <div class="alert alert-light border mt-3 mb-0 small">
            <strong>F10 Acceptance Rules:</strong>
            <span class="ms-2">&bull; <strong>No Silent Reassignment:</strong> Reassignment is blocked without a handover record from the current owner.</span>
            <span class="ms-2">&bull; <strong>Proportional Fairness Credit:</strong> Credit equals <code>task weight &times; recorded %</code> for each member.</span>
            <span class="ms-2">&bull; <strong>Immutable History:</strong> Recorded handovers are visible to all and cannot be edited or deleted.</span>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Left: Record Handover & Reassign Form -->
    <div class="col-lg-5">
        <div class="card bg-white shadow-sm border-0 h-100">
            <div class="card-header bg-white border-bottom py-3">
                <h2 class="h5 mb-0 fw-bold">Record Handover &amp; Reassign Task</h2>
                <small class="text-muted">Only the current owner can hand over an active assigned task</small>
            </div>
            <div class="card-body p-4">
                @if($reassignableTasks->count() > 0)
                    @php $firstTask = $reassignableTasks->first(); @endphp
                    <form id="handoverForm" method="POST" action="{{ route('handovers.store', $firstTask->id) }}">
                        @csrf
                        <div class="mb-3">
                            <label for="handoverTaskSelect" class="form-label fw-bold small">Select Assigned Task</label>
                            <select id="handoverTaskSelect" class="form-select">
                                @foreach($reassignableTasks as $t)
                                    @php
                                        $ownerName = $t->assignee->name ?? ('User #' . $t->assignee_id);
                                        $remPct = $t->remainingHandoverPercent();
                                    @endphp
                                    <option
                                        value="{{ $t->id }}"
                                        data-action="{{ route('handovers.store', $t->id) }}"
                                        data-owner-id="{{ $t->assignee_id }}"
                                        data-owner-name="{{ $ownerName }}"
                                        data-weight="{{ $t->difficulty_weight }}"
                                        data-remaining="{{ $remPct }}"
                                    >
                                        {{ $t->title }} (★{{ $t->difficulty_weight }} &bull; Owner: {{ $ownerName }} &bull; {{ $remPct }}% left)
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div id="handoverTaskMeta" class="alert alert-light border small py-2 px-3 mb-3">
                            <div>
                                Current Owner: <strong id="metaOwnerName">{{ $firstTask->assignee->name ?? 'Unassigned' }}</strong>
                                &bull; Remaining Share: <strong id="metaRemainingPct">{{ $firstTask->remainingHandoverPercent() }}%</strong>
                                &bull; Weight: <strong id="metaWeight">{{ $firstTask->difficulty_weight }}</strong> pts
                            </div>
                            <div id="metaActorWarning" class="text-danger mt-1" style="display: none;"></div>
                        </div>

                        <div class="mb-3">
                            <label for="to_user_id" class="form-label fw-bold small">Reassign To (New Owner) <span class="text-danger">*</span></label>
                            <select class="form-select" id="to_user_id" name="to_user_id" required>
                                <option value="">-- Select teammate --</option>
                                @foreach($members as $m)
                                    <option value="{{ $m->id }}">
                                        {{ $m->name }} ({{ $m->role_title ?? ucfirst($m->role ?? 'student') }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label for="percent_done" class="form-label fw-bold small mb-0">
                                    Percentage Completed by Previous Owner <span class="text-danger">*</span>
                                </label>
                                <span id="liveCreditPreview" class="badge bg-secondary">Credit: 0 pts</span>
                            </div>
                            <div class="input-group">
                                <input
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    max="100"
                                    class="form-control"
                                    id="percent_done"
                                    name="percent_done"
                                    placeholder="e.g. 40"
                                    required
                                >
                                <span class="input-group-text">%</span>
                            </div>
                            <div class="form-text small" id="liveSplitBreakdown">
                                Previous owner receives <code>weight &times; recorded %</code>; new owner receives the remaining percentage.
                            </div>
                        </div>

                        <div class="mb-4">
                            <label for="handover_note" class="form-label fw-bold small">Handover Note <span class="text-danger">*</span></label>
                            <textarea
                                class="form-control"
                                id="handover_note"
                                name="handover_note"
                                rows="3"
                                required
                                placeholder="Summarize what was completed, current blockers, and what remains for the next owner..."
                            ></textarea>
                        </div>

                        <button type="submit" class="btn btn-primary w-100">
                            Record Handover &amp; Reassign Task
                        </button>
                    </form>
                @else
                    <div class="text-center py-4 text-muted small">
                        No active assigned tasks are available to hand over in this team.
                    </div>
                @endif
            </div>
        </div>
    </div>

    <!-- Right: Handover Credit Allocation (Fairness Score Impact) -->
    <div class="col-lg-7">
        <div class="card bg-white shadow-sm border-0 h-100">
            <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h2 class="h5 mb-0 fw-bold">Handover Credit Division (Fairness Score)</h2>
                    <small class="text-muted">Credit = Task Weight &times; Recorded Percentage (counted in F7 fairness score once peer-verified)</small>
                </div>
                <span class="badge bg-primary">{{ $handedOverTasks->count() }} Handed-Over Task(s)</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle small">
                        <thead class="table-light">
                            <tr>
                                <th>Member</th>
                                <th class="text-center">Tasks</th>
                                <th class="text-center">Verified Credit (Fairness)</th>
                                <th class="text-center">Pending Credit</th>
                                <th class="text-end">Total Allocated</th>
                            </tr>
                        </thead>
                        <tbody>
                            @if(count($memberHandoverCredit) > 0)
                                @foreach($memberHandoverCredit as $row)
                                    <tr>
                                        <td>
                                            <strong>{{ $row['member']->name }}</strong>
                                            @if($team->leader_id && (int) $team->leader_id === (int) $row['member']->id)
                                                <span class="badge bg-dark ms-1">Leader</span>
                                            @endif
                                        </td>
                                        <td class="text-center">{{ $row['handed_over_tasks_count'] }}</td>
                                        <td class="text-center">
                                            <span class="badge bg-success">{{ $row['verified_credit'] }} pts</span>
                                        </td>
                                        <td class="text-center">
                                            <span class="badge bg-light text-dark border">{{ $row['pending_credit'] }} pts</span>
                                        </td>
                                        <td class="text-end fw-bold">{{ $row['total_credit'] }} pts</td>
                                    </tr>
                                @endforeach
                            @else
                                <tr>
                                    <td colspan="5" class="text-center py-4 text-muted">No team members found.</td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>

                @if($handedOverTasks->count() > 0)
                    <div class="p-3 border-top bg-light">
                        <h3 class="h6 fw-bold mb-2">Per-Task Credit Breakdown</h3>
                        @foreach($handedOverTasks as $hTask)
                            @php
                                $pctMap = $hTask->handoverPercentageAllocation();
                                $weightMap = $hTask->memberWeightAllocation();
                                $membersLookup = [];
                                foreach ($members as $m) {
                                    $membersLookup[(int) $m->id] = $m->name;
                                }
                                if ($hTask->assignee) {
                                    $membersLookup[(int) $hTask->assignee->id] = $hTask->assignee->name;
                                }
                                foreach ($hTask->handovers as $ho) {
                                    if ($ho->fromUser) {
                                        $membersLookup[(int) $ho->fromUser->id] = $ho->fromUser->name;
                                    }
                                    if ($ho->toUser) {
                                        $membersLookup[(int) $ho->toUser->id] = $ho->toUser->name;
                                    }
                                }
                            @endphp
                            <div class="border rounded bg-white p-2 mb-2 small">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span>
                                        <strong>{{ $hTask->title }}</strong>
                                        <span class="badge badge-weight-{{ $hTask->difficulty_weight }} ms-1">★ {{ $hTask->difficulty_weight }}</span>
                                    </span>
                                    @if($hTask->isVerified())
                                        <span class="badge bg-success">Verified &amp; Counted</span>
                                    @else
                                        <span class="badge bg-warning text-dark">{{ \App\Models\Task::STATUSES[$hTask->status] ?? $hTask->status }}</span>
                                    @endif
                                </div>
                                <div class="text-muted">
                                    @php $idx = 0; $cnt = count($pctMap); @endphp
                                    @foreach($pctMap as $uid => $pct)
                                        @php $pts = $weightMap[$uid] ?? round(((float) $hTask->difficulty_weight) * ($pct / 100.0), 2); @endphp
                                        <strong>{{ $membersLookup[$uid] ?? ('User #' . $uid) }}</strong>: {{ $pct }}% ({{ $pts }} pts)@if(++$idx < $cnt) &bull; @endif
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

<!-- Bottom: Immutable Handover History Log -->
<div class="card bg-white shadow-sm border-0">
    <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h2 class="h5 mb-0 fw-bold">
                <span class="badge bg-primary me-2">{{ count($handoverHistory) }}</span>
                Immutable Handover History Log
            </h2>
            <small class="text-muted">Recorded in <code>task_handovers</code> &mdash; visible to the team and permanently read-only</small>
        </div>
        <span class="badge bg-dark">Read-Only &bull; Cannot Be Edited</span>
    </div>
    <div class="card-body p-0">
        @if(count($handoverHistory) > 0)
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle small">
                    <thead class="table-light">
                        <tr>
                            <th>Recorded At</th>
                            <th>Task (Weight)</th>
                            <th>Previous Owner &rarr; New Owner</th>
                            <th class="text-center">% Done</th>
                            <th class="text-center">Credited Weight</th>
                            <th>Handover Note</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($handoverHistory as $entry)
                            @php
                                $h = $entry['handover'];
                                $t = $entry['task'];
                                $fromName = $entry['from_user'] ? $entry['from_user']->name : ('User #' . $h->from_user_id);
                                $toName = $entry['to_user'] ? $entry['to_user']->name : ('User #' . $h->to_user_id);
                            @endphp
                            <tr>
                                <td class="text-muted text-nowrap">
                                    {{ $h->created_at ? $h->created_at->format('M d, Y H:i') : 'Recorded' }}
                                </td>
                                <td>
                                    <strong>{{ $t->title }}</strong>
                                    <span class="badge badge-weight-{{ $t->difficulty_weight }} ms-1">★ {{ $t->difficulty_weight }}</span>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border">{{ $fromName }}</span>
                                    <span class="mx-1">&rarr;</span>
                                    <span class="badge bg-light text-dark border">{{ $toName }}</span>
                                </td>
                                <td class="text-center fw-bold">{{ number_format((float) $h->percent_done, 2) }}%</td>
                                <td class="text-center">
                                    <span class="badge bg-success">{{ $entry['credited_weight'] }} pts</span>
                                </td>
                                <td>{{ $h->handover_note }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="text-center py-4 text-muted small">
                No task handovers have been recorded yet for this team.
            </div>
        @endif
    </div>
</div>

<script>
(function () {
    var taskSelect = document.getElementById('handoverTaskSelect');
    var form = document.getElementById('handoverForm');
    var pctInput = document.getElementById('percent_done');
    var toUserSelect = document.getElementById('to_user_id');
    var metaOwner = document.getElementById('metaOwnerName');
    var metaRem = document.getElementById('metaRemainingPct');
    var metaWeight = document.getElementById('metaWeight');
    var metaWarn = document.getElementById('metaActorWarning');
    var creditBadge = document.getElementById('liveCreditPreview');
    var breakdown = document.getElementById('liveSplitBreakdown');
    var activeUserId = {{ $activeUser ? (int) $activeUser->id : 0 }};

    function updateTaskState() {
        if (!taskSelect || !form) return;
        var opt = taskSelect.options[taskSelect.selectedIndex];
        if (!opt) return;

        var action = opt.getAttribute('data-action');
        if (action) form.action = action;

        var ownerId = parseInt(opt.getAttribute('data-owner-id') || '0', 10);
        var ownerName = opt.getAttribute('data-owner-name') || 'Unknown';
        var weight = parseFloat(opt.getAttribute('data-weight') || '0');
        var remaining = parseFloat(opt.getAttribute('data-remaining') || '100');

        if (metaOwner) metaOwner.textContent = ownerName;
        if (metaRem) metaRem.textContent = remaining + '%';
        if (metaWeight) metaWeight.textContent = weight;
        if (pctInput) pctInput.max = remaining;

        if (metaWarn) {
            if (activeUserId !== ownerId) {
                metaWarn.textContent = 'Note: Active actor is not the current owner (' + ownerName + '). Switch Actor in the navbar before submitting.';
                metaWarn.style.display = 'block';
            } else {
                metaWarn.style.display = 'none';
            }
        }

        if (toUserSelect) {
            Array.prototype.forEach.call(toUserSelect.options, function (o) {
                if (!o.value) return;
                var isSame = parseInt(o.value, 10) === ownerId;
                o.disabled = isSame;
                if (isSame && o.selected) {
                    toUserSelect.value = '';
                }
            });
        }

        updateLiveCredit();
    }

    function updateLiveCredit() {
        if (!taskSelect || !pctInput || !creditBadge) return;
        var opt = taskSelect.options[taskSelect.selectedIndex];
        if (!opt) return;
        var weight = parseFloat(opt.getAttribute('data-weight') || '0');
        var remaining = parseFloat(opt.getAttribute('data-remaining') || '100');
        var val = parseFloat(pctInput.value);
        if (isNaN(val) || val < 0) {
            creditBadge.textContent = 'Credit: 0 pts';
            creditBadge.className = 'badge bg-secondary';
            return;
        }
        var prevPts = Math.round((weight * (val / 100)) * 100) / 100;
        var nextPct = Math.max(0, Math.round((remaining - val) * 100) / 100);
        var nextPts = Math.round((weight * (nextPct / 100)) * 100) / 100;

        if (val > remaining) {
            creditBadge.textContent = 'Exceeds ' + remaining + '% left';
            creditBadge.className = 'badge bg-danger';
        } else {
            creditBadge.textContent = 'Previous: ' + prevPts + ' pts | New: ' + nextPts + ' pts';
            creditBadge.className = 'badge bg-success';
        }
        if (breakdown) {
            breakdown.textContent = 'Previous owner keeps ' + val + '% (' + prevPts + ' pts); new owner holds ' + nextPct + '% (' + nextPts + ' pts) of ' + weight + ' weight.';
        }
    }

    if (taskSelect) {
        taskSelect.addEventListener('change', updateTaskState);
        updateTaskState();
    }
    if (pctInput) {
        pctInput.addEventListener('input', updateLiveCredit);
    }
})();
</script>
@endsection
