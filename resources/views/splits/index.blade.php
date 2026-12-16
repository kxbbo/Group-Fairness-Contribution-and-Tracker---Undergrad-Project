@extends('layouts.app')

@section('title', $team->name . ' — Shared-Task Splits F9 | FairShare')

@section('content')
<!-- Header & F9 Acceptance Rules -->
<div class="card bg-white shadow-sm border-0 mb-4">
    <div class="card-body p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-1 small">
                        <li class="breadcrumb-item"><a href="{{ route('splits.teams') }}">Task Splits</a></li>
                        <li class="breadcrumb-item active" aria-current="page">{{ $team->name }}</li>
                    </ol>
                </nav>
                <h1 class="h2 mb-1 fw-bold">{{ $team->name }} &mdash; Shared-Task Contribution Split (F9)</h1>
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
            </div>
        </div>

        <div class="alert alert-light border mt-3 mb-0 small">
            <strong>F9 Acceptance Rules:</strong>
            <span class="ms-2">&bull; <strong>Total 100%:</strong> Participant shares on a joint task must sum to 100%.</span>
            <span class="ms-2">&bull; <strong>All Must Confirm:</strong> A split counts toward fairness &amp; workload credit only after all participants confirm.</span>
            <span class="ms-2">&bull; <strong>Dispute Visibility:</strong> Mismatches flagged by participants are highlighted for the Team Leader and Instructor.</span>
        </div>
    </div>
</div>

<!-- Disputed Splits Banner (Leader & Instructor Only) -->
@if($canReviewDisputes && $disputedTasks->count() > 0)
    <div class="alert alert-danger shadow-sm mb-4" role="alert">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
            <div>
                <h2 class="h5 fw-bold mb-1">Disputed Contribution Splits ({{ $disputedTasks->count() }})</h2>
                <p class="small mb-0">Mismatches were flagged on the following joint tasks. Split credit is excluded until a new 100% split is declared and confirmed by all participants.</p>
            </div>
            <span class="badge bg-dark">Leader &amp; Instructor Alert</span>
        </div>
        <ul class="mb-0 mt-2 small">
            @foreach($disputedTasks as $dTask)
                @php
                    $note = $disputeNotes[(int) $dTask->id] ?? null;
                    $spIdx = 0;
                    $spTotal = $dTask->contributionSplits->count();
                @endphp
                <li class="mb-1">
                    <strong>{{ $dTask->title }}</strong>:
                    @foreach($dTask->contributionSplits as $sp)
                        {{ $sp->user->name ?? ('User #' . $sp->user_id) }} ({{ number_format((float) $sp->declared_percent, 0) }}% &ndash; {{ ucfirst($sp->status) }})@if(++$spIdx < $spTotal), @endif
                    @endforeach
                    @if($note)
                        &mdash; <em>{{ $note['user_name'] }}: &ldquo;{{ $note['reason'] }}&rdquo;</em>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
@endif

<div class="row g-4 mb-4">
    <!-- Declare / Update Joint Task Split Form -->
    <div class="col-lg-5">
        <div class="card bg-white shadow-sm border-0 h-100">
            <div class="card-header bg-white border-bottom py-3">
                <h2 class="h5 mb-0 fw-bold">Declare Joint Task Split</h2>
                <small class="text-muted">Select a task and assign percentages to at least 2 team members (total must equal 100%)</small>
            </div>
            <div class="card-body p-4">
                @if($tasks->count() > 0)
                    @php $firstTask = $tasks->first(); @endphp
                    <form id="declareSplitForm" method="POST" action="{{ route('splits.declare', $firstTask->id) }}">
                        @csrf
                        <div class="mb-3">
                            <label for="splitTaskSelect" class="form-label fw-bold small">Select Task</label>
                            <select id="splitTaskSelect" class="form-select">
                                @foreach($tasks as $t)
                                    <option value="{{ $t->id }}" data-action="{{ route('splits.declare', $t->id) }}">
                                        {{ $t->title }} (★ Weight {{ $t->difficulty_weight }} &bull; {{ \App\Models\Task::STATUSES[$t->status] ?? $t->status }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="form-label fw-bold small mb-0">Participant Percentages</span>
                                <span id="liveSplitTotal" class="badge bg-secondary">Total: 0%</span>
                            </div>
                            <div class="border rounded p-2 bg-light">
                                @foreach($members as $m)
                                    <div class="row align-items-center g-2 py-1 border-bottom">
                                        <div class="col-7 small">
                                            <strong>{{ $m->name }}</strong>
                                            @if($team->leader_id && (int) $team->leader_id === (int) $m->id)
                                                <span class="badge bg-dark ms-1">Leader</span>
                                            @endif
                                        </div>
                                        <div class="col-5">
                                            <div class="input-group input-group-sm">
                                                <input
                                                    type="number"
                                                    step="0.01"
                                                    min="0"
                                                    max="100"
                                                    class="form-control split-pct-input"
                                                    name="percentages[{{ $m->id }}]"
                                                    placeholder="0"
                                                >
                                                <span class="input-group-text">%</span>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            <div id="liveSplitHint" class="form-text small mt-1">
                                Leave non-participating members blank. At least 2 participants and an exact 100% sum are required.
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary w-100">
                            Declare Contribution Split (100%)
                        </button>
                    </form>
                @else
                    <div class="text-center py-4 text-muted small">
                        No tasks exist in this team yet. Create a task on the Kanban board first.
                    </div>
                @endif
            </div>
        </div>
    </div>

    <!-- Shared-Task Contribution Credit Summary -->
    <div class="col-lg-7">
        <div class="card bg-white shadow-sm border-0 h-100">
            <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h2 class="h5 mb-0 fw-bold">Shared-Task Credit Summary</h2>
                    <small class="text-muted">Only splits confirmed by all participants count toward credit</small>
                </div>
                <div class="d-flex gap-2 small">
                    <span class="badge bg-success">{{ $confirmedTasks->count() }} Confirmed</span>
                    <span class="badge bg-warning text-dark">{{ $pendingTasks->count() }} Pending</span>
                    @if($disputedTasks->count() > 0)
                        <span class="badge bg-danger">{{ $disputedTasks->count() }} Disputed</span>
                    @endif
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle small">
                        <thead class="table-light">
                            <tr>
                                <th>Member</th>
                                <th class="text-center">Confirmed Splits</th>
                                <th class="text-center">Confirmed Pts (Counted)</th>
                                <th class="text-center">Pending/Disputed Pts (Excluded)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @if(count($memberSplitCredit) > 0)
                                @foreach($memberSplitCredit as $row)
                                    <tr>
                                        <td>
                                            <strong>{{ $row['member']->name }}</strong>
                                            @if($team->leader_id && (int) $team->leader_id === (int) $row['member']->id)
                                                <span class="badge bg-dark ms-1">Leader</span>
                                            @endif
                                        </td>
                                        <td class="text-center">{{ $row['confirmed_count'] }}</td>
                                        <td class="text-center">
                                            <span class="badge bg-success">{{ $row['confirmed_points'] }} pts</span>
                                        </td>
                                        <td class="text-center">
                                            <span class="badge bg-light text-dark border">{{ $row['unconfirmed_points'] }} pts</span>
                                        </td>
                                    </tr>
                                @endforeach
                            @else
                                <tr>
                                    <td colspan="4" class="text-center py-4 text-muted">No team members found.</td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Joint Tasks & Participant Confirmation List -->
<div class="card bg-white shadow-sm border-0">
    <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
        <h2 class="h5 mb-0 fw-bold">
            <span class="badge bg-info text-dark me-2">{{ $jointTasks->count() }}</span>
            Joint Tasks &amp; Participant Confirmation
        </h2>
        <span class="small text-muted">Switch Actor in the top navbar to confirm or flag a mismatch as each participant</span>
    </div>
    <div class="card-body p-4">
        @forelse($jointTasks as $task)
            @php
                $splitStatus = $task->contributionSplitStatus();
                $totalPct = $task->contributionSplitTotal();
                $activeSplit = null;
                if ($activeUser) {
                    foreach ($task->contributionSplits as $sp) {
                        if ((int) $sp->user_id === (int) $activeUser->id) {
                            $activeSplit = $sp;
                            break;
                        }
                    }
                }
                $taskNote = $disputeNotes[(int) $task->id] ?? null;
                $existingPctMap = [];
                foreach ($task->contributionSplits as $sp) {
                    $existingPctMap[(int) $sp->user_id] = $sp->declared_percent;
                }
            @endphp
            <div class="border rounded p-3 mb-3 {{ $splitStatus === \App\Models\ContributionSplit::STATUS_DISPUTED ? 'border-danger' : '' }}">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                    <div>
                        <span class="badge badge-weight-{{ $task->difficulty_weight }} me-1">★ Weight {{ $task->difficulty_weight }}</span>
                        <span class="badge bg-light text-dark border me-1">{{ \App\Models\Task::STATUSES[$task->status] ?? $task->status }}</span>
                        <span class="badge bg-light text-dark border">Sum: {{ $totalPct }}%</span>
                    </div>
                    <div>
                        @if($splitStatus === \App\Models\ContributionSplit::STATUS_CONFIRMED)
                            <span class="badge bg-success">Confirmed &amp; Counted</span>
                        @elseif($splitStatus === \App\Models\ContributionSplit::STATUS_DISPUTED)
                            <span class="badge bg-danger">Disputed &mdash; Mismatch Flagged (Not Counted)</span>
                        @else
                            <span class="badge bg-warning text-dark">Pending All Confirmations (Not Counted)</span>
                        @endif
                    </div>
                </div>

                <h3 class="h5 fw-bold mb-2">{{ $task->title }}</h3>

                @if($splitStatus === \App\Models\ContributionSplit::STATUS_DISPUTED && $canReviewDisputes && $taskNote)
                    <div class="alert alert-danger py-2 px-3 small mb-3">
                        <strong>Flagged Mismatch ({{ $taskNote['user_name'] }}):</strong> {{ $taskNote['reason'] }}
                    </div>
                @endif

                <div class="table-responsive mb-3">
                    <table class="table table-sm table-bordered mb-0 align-middle small">
                        <thead class="table-light">
                            <tr>
                                <th>Participant</th>
                                <th class="text-center">Declared Share</th>
                                <th class="text-center">Weight Credit</th>
                                <th class="text-end">Confirmation Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($task->contributionSplits as $sp)
                                @php
                                    $sharePts = round(((float) $task->difficulty_weight) * ((float) $sp->declared_percent / 100.0), 2);
                                @endphp
                                <tr>
                                    <td><strong>{{ $sp->user->name ?? ('User #' . $sp->user_id) }}</strong></td>
                                    <td class="text-center fw-bold">{{ number_format((float) $sp->declared_percent, 2) }}%</td>
                                    <td class="text-center">
                                        @if($splitStatus === \App\Models\ContributionSplit::STATUS_CONFIRMED)
                                            <span class="text-success fw-bold">{{ $sharePts }} pts (Counted)</span>
                                        @else
                                            <span class="text-muted">{{ $sharePts }} pts (Pending)</span>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        @if($sp->status === \App\Models\ContributionSplit::STATUS_CONFIRMED)
                                            <span class="badge bg-success">Confirmed</span>
                                        @elseif($sp->status === \App\Models\ContributionSplit::STATUS_DISPUTED)
                                            <span class="badge bg-danger">Disputed</span>
                                        @else
                                            <span class="badge bg-warning text-dark">Pending</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <!-- Participant Actions -->
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    @if($activeSplit)
                        @if($activeSplit->status !== \App\Models\ContributionSplit::STATUS_CONFIRMED)
                            <form method="POST" action="{{ route('splits.confirm', $task->id) }}" class="d-inline">
                                @csrf
                                <button type="submit" class="btn btn-success btn-sm">
                                    ✓ Confirm My {{ number_format((float) $activeSplit->declared_percent, 0) }}% Share
                                </button>
                            </form>
                        @else
                            <span class="badge bg-light text-success border py-2 px-3">
                                ✓ You confirmed your {{ number_format((float) $activeSplit->declared_percent, 0) }}% share
                            </span>
                        @endif

                        <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#disputeModal{{ $task->id }}">
                            Flag Mismatch / Dispute
                        </button>
                    @else
                        <span class="small text-muted">
                            You ({{ $activeUser->name ?? 'Actor' }}) are not listed as a participant on this joint task. Switch actor in navbar to confirm or dispute.
                        </span>
                    @endif

                    <button type="button" class="btn btn-outline-secondary btn-sm ms-auto" data-bs-toggle="modal" data-bs-target="#reviseModal{{ $task->id }}">
                        Revise Split
                    </button>
                </div>
            </div>

            <!-- Dispute Modal -->
            @if($activeSplit)
                <div class="modal fade" id="disputeModal{{ $task->id }}" tabindex="-1" aria-labelledby="disputeModalLabel{{ $task->id }}" aria-hidden="true">
                    <div class="modal-dialog">
                        <div class="modal-content">
                            <form method="POST" action="{{ route('splits.dispute', $task->id) }}">
                                @csrf
                                <div class="modal-header">
                                    <h5 class="modal-title" id="disputeModalLabel{{ $task->id }}">Flag Split Mismatch: {{ $task->title }}</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <p class="small text-muted">
                                        Flagging a mismatch pauses split credit and alerts the <strong>Team Leader</strong> and <strong>Course Instructor</strong>.
                                    </p>
                                    <div class="mb-3">
                                        <label for="disputeReason{{ $task->id }}" class="form-label fw-bold">Mismatch Reason (Optional)</label>
                                        <textarea class="form-control" id="disputeReason{{ $task->id }}" name="reason" rows="3" placeholder="e.g., I implemented the API and tests, so my share should be 60% rather than 40%."></textarea>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" class="btn btn-danger">Flag Mismatch</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            @endif

            <!-- Revise Split Modal -->
            <div class="modal fade" id="reviseModal{{ $task->id }}" tabindex="-1" aria-labelledby="reviseModalLabel{{ $task->id }}" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <form method="POST" action="{{ route('splits.declare', $task->id) }}">
                            @csrf
                            <div class="modal-header">
                                <h5 class="modal-title" id="reviseModalLabel{{ $task->id }}">Revise Split: {{ $task->title }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <p class="small text-muted">
                                    Propose updated percentages summing to <strong>100%</strong>. Revising clears any previous dispute and requires all teammates to re-confirm.
                                </p>
                                @foreach($members as $m)
                                    <div class="row align-items-center g-2 mb-2">
                                        <div class="col-7 small"><strong>{{ $m->name }}</strong></div>
                                        <div class="col-5">
                                            <div class="input-group input-group-sm">
                                                <input
                                                    type="number"
                                                    step="0.01"
                                                    min="0"
                                                    max="100"
                                                    class="form-control"
                                                    name="percentages[{{ $m->id }}]"
                                                    value="{{ isset($existingPctMap[(int) $m->id]) ? $existingPctMap[(int) $m->id] : '' }}"
                                                    placeholder="0"
                                                >
                                                <span class="input-group-text">%</span>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-primary">Save Revised Split</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @empty
            <div class="text-center py-4 text-muted">
                No joint task splits have been declared yet for this team. Use the form above to split a task among 2 or more members.
            </div>
        @endforelse
    </div>
</div>

<script>
(function () {
    var taskSelect = document.getElementById('splitTaskSelect');
    var splitForm = document.getElementById('declareSplitForm');
    if (taskSelect && splitForm) {
        taskSelect.addEventListener('change', function () {
            var opt = taskSelect.options[taskSelect.selectedIndex];
            if (opt && opt.getAttribute('data-action')) {
                splitForm.action = opt.getAttribute('data-action');
            }
        });
    }

    var pctInputs = document.querySelectorAll('.split-pct-input');
    var totalBadge = document.getElementById('liveSplitTotal');
    function updateLiveTotal() {
        if (!totalBadge) return;
        var sum = 0;
        var participants = 0;
        pctInputs.forEach(function (inp) {
            var val = parseFloat(inp.value);
            if (!isNaN(val) && val > 0) {
                sum += val;
                participants++;
            }
        });
        sum = Math.round(sum * 100) / 100;
        totalBadge.textContent = 'Total: ' + sum + '% (' + participants + ' participants)';
        totalBadge.className = 'badge ' + (Math.abs(sum - 100) <= 0.01 && participants >= 2 ? 'bg-success' : 'bg-secondary');
    }
    pctInputs.forEach(function (inp) {
        inp.addEventListener('input', updateLiveTotal);
    });
})();
</script>
@endsection
