@extends('layouts.app')

@section('title', $team->name . ' — Peer-Verified Completion F7 | FairShare')

@section('content')
<!-- Header & F7 Rules Summary -->
<div class="card bg-white shadow-sm border-0 mb-4">
    <div class="card-body p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-1 small">
                        <li class="breadcrumb-item"><a href="{{ route('verifications.teams') }}">Peer Verification</a></li>
                        <li class="breadcrumb-item active" aria-current="page">{{ $team->name }}</li>
                    </ol>
                </nav>
                <h1 class="h2 mb-1 fw-bold">{{ $team->name }} &mdash; Peer-Verified Completion (F7)</h1>
                <p class="text-muted small mb-0">
                    Course: <strong>{{ $team->course->code ?? 'CSE470' }}</strong> &bull;
                    Current Reviewer: <strong>{{ $activeUser->name ?? 'Nobody' }}</strong>
                    (switch actor in top navbar to test non-assignee verification)
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('tasks.index', $team->id) }}" class="btn btn-outline-primary">
                    &larr; Kanban Board (F6)
                </a>
                <a href="{{ route('evidence.tasks') }}" class="btn btn-outline-secondary">
                    Evidence Vault (F11)
                </a>
            </div>
        </div>

        <div class="alert alert-light border mt-3 mb-0 small">
            <strong>F7 Acceptance Rules:</strong>
            <span class="ms-2">&bull; <strong>No Self-Verification:</strong> Assignee cannot verify their own task.</span>
            <span class="ms-2">&bull; <strong>Evidence Required:</strong> Tasks without attached evidence cannot be verified.</span>
            <span class="ms-2">&bull; <strong>Mandatory Return Reason:</strong> Returning a task requires a written explanation.</span>
            <span class="ms-2">&bull; <strong>Fairness Score:</strong> Only peer-verified tasks count toward contribution points.</span>
        </div>
    </div>
</div>

<!-- 1. Tasks Awaiting Peer Verification (In Review) -->
<div class="card bg-white shadow-sm border-0 mb-4">
    <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
        <h2 class="h5 mb-0 fw-bold">
            <span class="badge bg-warning text-dark me-2">{{ $reviewTasks->count() }}</span>
            Tasks Awaiting Peer Review
        </h2>
        <span class="small text-muted">Review attached evidence before verifying or returning</span>
    </div>
    <div class="card-body p-4">
        @forelse($reviewTasks as $task)
            @php
                $isAssignee = $activeUser && $task->assignee_id && (int)$task->assignee_id === (int)$activeUser->id;
                $canReview = $activeUser && !$isAssignee;
                $evidenceCount = $task->evidenceFiles->count();
                $hasEvidence = $evidenceCount > 0;
            @endphp
            <div class="border rounded p-3 mb-3">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                    <div>
                        <span class="badge badge-weight-{{ $task->difficulty_weight }} me-1">★ Weight {{ $task->difficulty_weight }}</span>
                        <span class="badge bg-light text-dark border me-1">
                            Assignee: <strong>{{ $task->assignee->name ?? 'Unassigned' }}</strong>
                        </span>
                        @if($task->due_date)
                            <span class="small text-muted">Due: {{ $task->due_date->format('M d, Y') }}</span>
                        @endif
                    </div>
                    <div>
                        @if($hasEvidence)
                            <span class="badge bg-success">{{ $evidenceCount }} Evidence File(s) Attached</span>
                        @else
                            <span class="badge bg-danger">No Evidence Attached</span>
                        @endif
                    </div>
                </div>

                <h3 class="h5 fw-bold mb-1">{{ $task->title }}</h3>
                @if($task->description)
                    <p class="text-muted small mb-3">{{ $task->description }}</p>
                @endif

                <!-- Attached Evidence Preview -->
                <div class="bg-light rounded p-3 mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <strong class="small">Attached Evidence (F11)</strong>
                        <a href="{{ route('evidence.index', $task->id) }}" class="small text-decoration-none">
                            Open in Evidence Vault &rarr;
                        </a>
                    </div>
                    @if($hasEvidence)
                        <ul class="list-unstyled mb-0 small">
                            @foreach($task->evidenceFiles as $file)
                                <li class="d-flex flex-wrap justify-content-between align-items-center py-1 border-bottom">
                                    <span>
                                        📎 <strong>{{ $file->file_name }}</strong>
                                        <span class="badge bg-secondary ms-1">v{{ $file->version }}</span>
                                        @if($file->notes)
                                            <span class="text-muted ms-2">&mdash; {{ $file->notes }}</span>
                                        @endif
                                    </span>
                                    <a href="{{ route('evidence.download', [$task->id, $file->id]) }}" class="btn btn-sm btn-outline-secondary py-0 px-2">
                                        Download
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <div class="text-danger small">
                            ⚠ This task has no attached evidence. Per F7 rules, it <strong>cannot be verified</strong> until the assignee uploads deliverable evidence in the Evidence Vault.
                        </div>
                    @endif
                </div>

                <!-- Verification & Return Controls -->
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    @if(!$canReview)
                        <button class="btn btn-outline-secondary btn-sm" disabled title="Assignee cannot verify or return their own task.">
                            🔒 You are the Assignee (Switch actor in navbar to review)
                        </button>
                    @else
                        @if($hasEvidence)
                            <form method="POST" action="{{ route('verifications.verify', $task->id) }}" class="d-flex flex-wrap gap-2 align-items-center flex-grow-1">
                                @csrf
                                <input type="text" name="notes" class="form-control form-control-sm" style="max-width: 320px;" placeholder="Optional verification note...">
                                <button type="submit" class="btn btn-success btn-sm">
                                    ✓ Verify Evidence &amp; Mark Done
                                </button>
                            </form>
                        @else
                            <button class="btn btn-outline-danger btn-sm" disabled title="Cannot verify a task without attached evidence.">
                                🚫 Cannot Verify Without Evidence
                            </button>
                        @endif

                        <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#f7ReturnModal{{ $task->id }}">
                            &larr; Return with Reason
                        </button>
                    @endif
                </div>
            </div>

            <!-- Return Modal -->
            <div class="modal fade" id="f7ReturnModal{{ $task->id }}" tabindex="-1" aria-labelledby="f7ReturnModalLabel{{ $task->id }}" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <form method="POST" action="{{ route('verifications.return', $task->id) }}">
                            @csrf
                            <div class="modal-header">
                                <h5 class="modal-title" id="f7ReturnModalLabel{{ $task->id }}">Return Task: {{ $task->title }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <p class="small text-muted">
                                    Returning this task moves it back to <strong>In Progress</strong> so <strong>{{ $task->assignee->name ?? 'the assignee' }}</strong> can address the feedback.
                                </p>
                                <div class="mb-3">
                                    <label for="f7Reason{{ $task->id }}" class="form-label fw-bold">Mandatory Return Reason <span class="text-danger">*</span></label>
                                    <textarea class="form-control" id="f7Reason{{ $task->id }}" name="return_reason" rows="3" required placeholder="Explain what is missing or needs revision..."></textarea>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-danger">Return for Revisions</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @empty
            <div class="text-center py-4 text-muted">
                No tasks are currently awaiting peer review in <strong>In Review</strong>.
            </div>
        @endforelse
    </div>
</div>

<!-- 2. Fairness Score Impact (Only Verified Tasks Count) -->
<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card bg-white shadow-sm border-0 h-100">
            <div class="card-header bg-white border-bottom py-3">
                <h2 class="h5 mb-0 fw-bold">Fairness Score Task Contribution</h2>
                <small class="text-muted">Only peer-verified tasks count toward fairness score points</small>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle small">
                        <thead class="table-light">
                            <tr>
                                <th>Member</th>
                                <th class="text-center">Verified Tasks</th>
                                <th class="text-center">Verified Pts (Counted)</th>
                                <th class="text-center">Unverified Pts (Excluded)</th>
                                <th class="text-end">Verified Share</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($memberFairness as $row)
                                <tr>
                                    <td><strong>{{ $row['member']->name }}</strong></td>
                                    <td class="text-center">{{ $row['verified_count'] }}</td>
                                    <td class="text-center"><span class="badge bg-success">{{ $row['verified_points'] }} pts</span></td>
                                    <td class="text-center"><span class="badge bg-light text-dark border">{{ $row['pending_points'] }} pts</span></td>
                                    <td class="text-end fw-bold">{{ $row['fairness_share'] }}%</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="table-light">
                            <tr>
                                <th>Team Total</th>
                                <th class="text-center">{{ $verifiedTasks->count() }}</th>
                                <th class="text-center">{{ $verifiedWeight }} pts</th>
                                <th class="text-center">{{ $unverifiedWeight }} pts</th>
                                <th class="text-end">{{ $verifiedWeight > 0 ? '100%' : '0%' }}</th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- 3. Verification Audit History -->
    <div class="col-lg-6">
        <div class="card bg-white shadow-sm border-0 h-100">
            <div class="card-header bg-white border-bottom py-3">
                <h2 class="h5 mb-0 fw-bold">Verification &amp; Return Audit Log</h2>
                <small class="text-muted">Recorded in <code>task_verifications</code></small>
            </div>
            <div class="card-body p-3" style="max-height: 360px; overflow-y: auto;">
                @forelse($auditHistory as $entry)
                    @php
                        $v = $entry['verification'];
                        $t = $entry['task'];
                        $verifier = $entry['verifier'];
                    @endphp
                    <div class="border-bottom pb-2 mb-2 small">
                        <div class="d-flex justify-content-between align-items-center">
                            <span>
                                @if($v->action === \App\Models\TaskVerification::ACTION_VERIFIED)
                                    <span class="badge bg-success">Verified</span>
                                @else
                                    <span class="badge bg-danger">Returned</span>
                                @endif
                                <strong class="ms-1">{{ $t->title }}</strong>
                            </span>
                            <span class="text-muted">
                                {{ $v->created_at ? $v->created_at->format('M d, H:i') : '' }}
                            </span>
                        </div>
                        <div class="text-muted mt-1">
                            Reviewer: <strong>{{ $verifier->name ?? 'Unknown' }}</strong>
                            @if($v->notes)
                                &bull; "{{ $v->notes }}"
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="text-center py-4 text-muted small">
                        No verification or return actions recorded yet for this team.
                    </div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
