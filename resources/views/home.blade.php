@extends('layouts.app')

@section('title', 'FairShare: Fair Credit for Group Projects')

@section('content')
<section class="fs-hero py-4">
    <div class="row align-items-center g-5">
        <div class="col-lg-6">
            <h1 class="display-4 fw-bold">Every teammate’s share, on the record.</h1>
            <p class="fs-lead mt-3">
                FairShare shows instructors who did what in university group projects. Work is planned with difficulty weights, backed by verifiable evidence, peer-reviewed, and turned into an explainable fairness score.
            </p>
            <div class="d-flex flex-wrap gap-2 mt-4">
                <a class="btn btn-lg btn-dark" href="{{ route('courses.index') }}">
                    <strong>F1: Courses &amp; Formula &rarr;</strong>
                </a>
                <a class="btn btn-lg btn-success" href="{{ route('tasks.teams') }}">
                    <strong>Open F6: Task Board &rarr;</strong>
                </a>
                <a class="btn btn-lg btn-outline-dark" href="{{ route('evidence.tasks') }}">
                    <strong>F11: Evidence Vault</strong>
                </a>
                <a class="btn btn-lg btn-primary" href="{{ route('evaluations.index') }}">
                    <strong>F16: Peer Evaluations &rarr;</strong>
                </a>
                <a class="btn btn-lg btn-warning" href="{{ route('fairness.index') }}">
                    <strong>F18: Fairness Breakdown &rarr;</strong>
                </a>
                <a class="btn btn-lg btn-outline-secondary" href="{{ route('concerns.index') }}">
                    <strong>F19: Concerns</strong>
                </a>
                <a class="btn btn-lg btn-outline-primary" href="{{ route('reports.index') }}">
                    <strong>F20: Grades &amp; Export</strong>
                </a>
            </div>
        </div>
        <div class="col-lg-6">
            <article class="fs-score">
                <header class="d-flex justify-content-between align-items-end mb-3">
                    <div>
                        <p class="fs-score-title mb-0"><strong>Fairness Score Breakdown</strong><br><span class="text-muted">Sample Member (Course: CSE470)</span></p>
                    </div>
                    <div class="fs-score-num text-success fw-bold display-5">79<small class="fs-6 text-muted">/100</small></div>
                </header>
                <div class="progress mb-3" style="height: 18px;">
                    <div class="progress-bar bg-success" role="progressbar" style="width: 24.6%" title="Verified tasks (24.6%)"></div>
                    <div class="progress-bar bg-warning" role="progressbar" style="width: 22.8%" title="Peer rating (22.8%)"></div>
                    <div class="progress-bar bg-info" role="progressbar" style="width: 10.5%" title="Approved hours (10.5%)"></div>
                    <div class="progress-bar bg-danger" role="progressbar" style="width: 12.0%" title="Evidence (12.0%)"></div>
                    <div class="progress-bar bg-secondary" role="progressbar" style="width: 9.0%" title="Attendance (9.0%)"></div>
                </div>
                <ul class="fs-rows">
                    <li><i class="c-tasks"></i><span>Verified tasks (Weight 1-5)</span><span class="calc">82 &times; 30%</span><b>24.6</b></li>
                    <li><i class="c-peer"></i><span>Peer evaluation</span><span class="calc">76 &times; 30%</span><b>22.8</b></li>
                    <li><i class="c-hours"></i><span>Approved hours</span><span class="calc">70 &times; 15%</span><b>10.5</b></li>
                    <li><i class="c-evidence"></i><span>Evidence vault</span><span class="calc">80 &times; 15%</span><b>12.0</b></li>
                    <li><i class="c-attend"></i><span>Meeting attendance</span><span class="calc">90 &times; 10%</span><b>9.0</b></li>
                </ul>
                <p class="fs-note mb-0 text-muted small">Configured via F1 formula weights (must sum to 100%).</p>
            </article>
        </div>
    </div>
</section>

<section class="fs-section my-5 pt-4 border-top">
    <h2 class="mb-4">Implemented Features in this Workspace</h2>
    <div class="row g-4">

        <div class="col-md-6 col-xl-3">
            <div class="card h-100 shadow-sm border-success">
                <div class="card-header bg-success text-white">
                    <span class="badge bg-light text-dark me-2">Sprint 1</span>
                    <strong>F5: Team Pulse Dashboard (M1)</strong>
                </div>

                <div class="card-body">
                    <p class="card-text">
                        Monitor team progress and individual contributions.
                    </p>

                    <ul class="small">
                        <li>Team members overview</li>
                        <li>Weighted task progress</li>
                        <li>Upcoming milestones</li>
                        <li>Workload per member</li>
                        <li>Latest 20 activity events</li>
                    </ul>

                    <a href="{{ route('pulse.teams') }}"
                       class="btn btn-outline-success btn-sm">
                        Open Team Pulse &rarr;
                    </a>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="card h-100 shadow-sm border-primary">
                <div class="card-header bg-primary text-white">
                    <span class="badge bg-light text-dark me-2">Sprint 2</span>
                    <strong>F2: Team Formation (M1)</strong>
                </div>
                <div class="card-body">
                    <p class="card-text">
                        Form and manage the teams of a course:
                    </p>
                    <ul class="small">
                        <li>Instructor assignment or invite code</li>
                        <li><strong>Rule:</strong> team size limits (full team rejects joins)</li>
                        <li>Leader designation and transfer history</li>
                        <li><strong>Rule:</strong> locked teams reject joins and transfers</li>
                    </ul>
                    <a href="{{ route('teams.index') }}" class="btn btn-outline-primary btn-sm">Open Teams &rarr;</a>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="card h-100 shadow-sm border-dark">
                <div class="card-header bg-dark text-white">
                    <span class="badge bg-light text-dark me-2">Sprint 1</span>
                    <strong>F1: Course Setup (M1)</strong>
                </div>
                <div class="card-body">
                    <p class="card-text">
                        Instructors configure each course and its fairness formula:
                    </p>
                    <ul class="small">
                        <li>Course code, title, team size limits</li>
                        <li>Evaluation rounds and milestones</li>
                        <li><strong>Rule:</strong> the 5 formula weights must total 100.</li>
                        <li><strong>Rule:</strong> weight changes are audit-logged.</li>
                    </ul>
                    <a href="{{ route('courses.index') }}" class="btn btn-outline-dark btn-sm">Open Courses &rarr;</a>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="card h-100 shadow-sm border-success">
                <div class="card-header bg-success text-white">
                    <span class="badge bg-light text-dark me-2">Sprint 1</span>
                    <strong>F6: Weighted Tasks (M2)</strong>
                </div>
                <div class="card-body">
                    <p class="card-text">
                        A full 4-column Kanban task board (<strong>To Do</strong>, <strong>In Progress</strong>, <strong>In Review</strong>, <strong>Done</strong>):
                    </p>
                    <ul class="small">
                        <li>Difficulty weight between <strong>1 and 5</strong></li>
                        <li>Assignee and due date</li>
                        <li><strong>Rule:</strong> Only assignee can start task.</li>
                        <li><strong>Rule:</strong> Teammate peer verification for Done.</li>
                    </ul>
                    <a href="{{ route('tasks.teams') }}" class="btn btn-outline-success btn-sm">View Task Boards &rarr;</a>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="card h-100 shadow-sm border-warning">
                <div class="card-header bg-warning text-dark">
                    <span class="badge bg-dark text-white me-2">Sprint 1</span>
                    <strong>F8: Workload Advisor</strong>
                </div>
                <div class="card-body">
                    <p class="card-text">
                        Detects workload imbalances across task weights against configurable thresholds:
                    </p>
                    <ul class="small">
                        <li>Calculates each member&rsquo;s share vs equal share</li>
                        <li>Flags &ldquo;Carrying the team&rdquo; (hero) &amp; &ldquo;Low contribution&rdquo;</li>
                        <li>Recalculated after every task change</li>
                        <li>Warnings shown to leader &amp; instructor</li>
                    </ul>
                    <a href="{{ route('workload.teams') }}" class="btn btn-outline-dark btn-sm">Open Workload Advisor &rarr;</a>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="card h-100 shadow-sm border-info">
                <div class="card-header bg-info text-dark">
                    <span class="badge bg-dark text-white me-2">Sprint 1</span>
                    <strong>F9: Shared-Task Splits</strong>
                </div>
                <div class="card-body">
                    <p class="card-text">
                        Fair contribution splits on joint tasks with teammate confirmation:
                    </p>
                    <ul class="small">
                        <li>Participants declare shares totaling <strong>100%</strong></li>
                        <li>Counts only after all participants confirm</li>
                        <li>Mismatches flagged as disputed</li>
                        <li>Disputed splits visible to leader &amp; instructor</li>
                    </ul>
                    <a href="{{ route('splits.teams') }}" class="btn btn-outline-dark btn-sm">Open Task Splits &rarr;</a>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="card h-100 shadow-sm border-secondary">
                <div class="card-header bg-secondary text-white">
                    <span class="badge bg-light text-dark me-2">Sprint 1</span>
                    <strong>F10: Handover Credit Log</strong>
                </div>
                <div class="card-body">
                    <p class="card-text">
                        Reassign tasks safely with recorded progress and immutable handover history:
                    </p>
                    <ul class="small">
                        <li>Reassignment blocked without handover record</li>
                        <li>Previous owner logs % completed and note</li>
                        <li>Credit divided by weight &times; recorded %</li>
                        <li>History is visible and cannot be edited</li>
                    </ul>
                    <a href="{{ route('handovers.teams') }}" class="btn btn-outline-dark btn-sm">Open Handover Log &rarr;</a>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="card h-100 shadow-sm border-primary">
                <div class="card-header bg-primary text-white">
                    <span class="badge bg-light text-dark me-2">Sprint 1</span>
                    <strong>F11: Evidence Vault (M3)</strong>
                </div>
                <div class="card-body">
                    <p class="card-text">
                        Verifiable contribution deliverables linked directly to tasks:
                    </p>
                    <ul class="small">
                        <li>Upload deliverables associated with tasks</li>
                        <li>Automatic SHA-256 cryptographic hashing</li>
                        <li>Incremental versioning (v1, v2, ...)</li>
                        <li>Secure download &amp; audit tracking</li>
                    </ul>
                    <a href="{{ route('evidence.tasks') }}" class="btn btn-outline-primary btn-sm">Open Evidence Vault &rarr;</a>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="card h-100 shadow-sm border-info">
                <div class="card-header bg-info text-dark">
                    <span class="badge bg-dark text-white me-2">Sprint 1–2</span>
                    <strong>F16 &amp; F17: Peer Evaluations &amp; Integrity (M4)</strong>
                </div>
                <div class="card-body">
                    <p class="card-text">
                        Anonymous peer evaluation rounds with Python FastAPI integrity verification:
                    </p>
                    <ul class="small">
                        <li><strong>F16:</strong> Anonymous 1–5 ratings (no self-rating, 1 submission).</li>
                        <li><strong>F17:</strong> Python FastAPI rule checks + automatic PHP fallback flag uniform scoring, reciprocal collusion &amp; outliers.</li>
                    </ul>
                    <a href="{{ route('evaluations.index') }}" class="btn btn-outline-primary btn-sm">Open Peer Evaluations &rarr;</a>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="card h-100 shadow-sm border-warning">
                <div class="card-header bg-warning text-dark">
                    <span class="badge bg-dark text-white me-2">Sprint 3</span>
                    <strong>F18: Fairness Engine &amp; Simulator (M4)</strong>
                </div>
                <div class="card-body">
                    <p class="card-text">
                        Explainable weighted fairness calculation with interactive formula simulation:
                    </p>
                    <ul class="small">
                        <li><strong>Multi-Factor:</strong> F6–F10 tasks, F16–F17 AI-filtered peer scores, F12 hours/plausibility, F11 evidence &amp; F13 meetings.</li>
                        <li><strong>What-If Simulator:</strong> Test weight changes with Chart.js visuals without mutating stored scores.</li>
                    </ul>
                    <a href="{{ route('fairness.index') }}" class="btn btn-outline-dark btn-sm">Open Fairness Breakdown &rarr;</a>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="card h-100 shadow-sm border-secondary">
                <div class="card-header bg-secondary text-white">
                    <span class="badge bg-light text-dark me-2">Sprint 4</span>
                    <strong>F19: Confidential Concerns (M4)</strong>
                </div>
                <div class="card-body">
                    <p class="card-text">
                        Private student-to-instructor concern reporting with strict confidentiality:
                    </p>
                    <ul class="small">
                        <li>Visible strictly to the <strong>student author &amp; instructor</strong>.</li>
                        <li>Status workflow (Pending, Under Review, Resolved, Dismissed).</li>
                    </ul>
                    <a href="{{ route('concerns.index') }}" class="btn btn-outline-dark btn-sm">Open Confidential Concerns &rarr;</a>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="card h-100 shadow-sm border-dark">
                <div class="card-header bg-dark text-white">
                    <span class="badge bg-light text-dark me-2">Sprint 4</span>
                    <strong>F20: Grades &amp; Export (M4)</strong>
                </div>
                <div class="card-body">
                    <p class="card-text">
                        Suggested grade multipliers with override justification and CSV/PDF reports:
                    </p>
                    <ul class="small">
                        <li>Mandatory written justification for grade factor overrides.</li>
                        <li>Downloadable CSV &amp; PDF exports matching on-screen totals.</li>
                    </ul>
                    <a href="{{ route('reports.index') }}" class="btn btn-outline-dark btn-sm">Grades &amp; Export &rarr;</a>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection
