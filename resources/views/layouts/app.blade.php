<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'FairShare: Group Project Contribution & Fairness Tracker')</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500;12..96,700&family=Figtree:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="{{ asset('css/fairshare.css') }}" rel="stylesheet">
    <style>
        .badge-weight-1 { background-color: #A7B58B; color: #2B2118; }
        .badge-weight-2 { background-color: #88A060; color: #fff; }
        .badge-weight-3 { background-color: #D29A2E; color: #2B2118; }
        .badge-weight-4 { background-color: #C06830; color: #fff; }
        .badge-weight-5 { background-color: #8E4150; color: #fff; }
        .kanban-column {
            background-color: var(--paper, #F8F3E6);
            border: 1px solid var(--line, rgba(43,33,24,.18));
            border-radius: 12px;
            padding: 1rem;
            min-height: 520px;
        }
        .kanban-card {
            background: #fff;
            border: 1px solid var(--line, rgba(43,33,24,.18));
            border-radius: 8px;
            padding: 1rem;
            margin-bottom: 0.85rem;
            box-shadow: 0 2px 4px rgba(43,33,24,0.06);
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }
        .kanban-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(43,33,24,0.12);
        }
    </style>
    @stack('styles')
</head>
<body>
<a class="fs-skip" href="#main">Skip to content</a>

<header class="fs-nav">
    <nav class="container navbar navbar-expand-lg p-0" aria-label="Main">
        <a class="fs-brand" href="{{ route('home') }}">
            <span class="fs-mark" aria-hidden="true"></span>FairShare
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#fsMenu" aria-controls="fsMenu" aria-expanded="false" aria-label="Toggle menu">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse justify-content-between align-items-lg-center ms-lg-4" id="fsMenu">
            <ul class="navbar-nav align-items-lg-center gap-lg-1">
                <li class="nav-item">
                    <a class="nav-link" href="{{ route('home') }}">Home</a>
                </li>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        Courses &amp; Teams
                    </a>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="{{ route('courses.index') }}">F1: Courses &amp; Formula</a></li>
                        <li><a class="dropdown-item" href="{{ route('teams.index') }}">F2: Teams</a></li>
                        <li><a class="dropdown-item"
    href="{{ route('charters.index') }}">F3: Team Charters</a></li>
    <li><a class="dropdown-item" href="{{ route('skills.edit') }}">F4: My Skills &amp; Availability</a></li>
<li><a class="dropdown-item" href="{{ route('suggestions.index') }}">F4: Team Suggestions</a></li>
                        <li><a class="dropdown-item" href="{{ route('pulse.teams') }}">F5: Team Pulse</a></li>
                    </ul>
                </li>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        Tasks &amp; Fairness
                    </a>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="{{ route('tasks.teams') }}">F6: Task Board</a></li>
                        <li><a class="dropdown-item" href="{{ route('verifications.teams') }}">F7: Peer Verification</a></li>
                        <li><a class="dropdown-item" href="{{ route('workload.teams') }}">F8: Workload Advisor</a></li>
                        <li><a class="dropdown-item" href="{{ route('splits.teams') }}">F9: Task Splits</a></li>
                        <li><a class="dropdown-item" href="{{ route('handovers.teams') }}">F10: Handover Credit Log</a></li>
                    </ul>
                </li>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        Logs &amp; Evidence
                    </a>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="{{ route('evidence.tasks') }}">F11: Evidence Vault</a></li>
                        <li><a class="dropdown-item" href="{{ route('time-logs.index') }}">F12: Time Logs</a></li>
                        <li><a class="dropdown-item" href="{{ route('meetings.teams') }}">F13: Meetings</a></li>
                    </ul>
                </li>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        Meetings &amp; Analytics
                    </a>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="{{ route('meetings.teams') }}">F13: Meetings</a></li>
                        <li><a class="dropdown-item" href="{{ route('analytics.teams') }}">F14: Contribution Analytics</a></li>
                        <li><a class="dropdown-item" href="{{ route('rush.teams') }}">F15: Rush Detector</a></li>
                    </ul>
                </li>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        Fairness &amp; Grading
                    </a>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="{{ route('evaluations.index') }}">F16–F17: Peer Evaluations &amp; ML</a></li>
                        <li><a class="dropdown-item" href="{{ route('fairness.index') }}">F18: Fairness Breakdown &amp; Simulator</a></li>
                        <li><a class="dropdown-item" href="{{ route('concerns.index') }}">F19: Confidential Concerns</a></li>
                        <li><a class="dropdown-item" href="{{ route('reports.index') }}">F20: Grade Factors &amp; Exports</a></li>
                    </ul>
                </li>
            </ul>

            <!-- Active User Switcher for Testing Rules -->
            @php
                try {
                    $allUsers = \App\Models\User::orderBy('name')->get();
                } catch (\Throwable $e) {
                    $allUsers = collect([]);
                }
                $currentUserId = session('active_user_id', 1);
                $currentUser = $allUsers->firstWhere('id', $currentUserId) ?? $allUsers->first();
            @endphp
            <div class="d-flex align-items-center mt-2 mt-lg-0">
                <form action="{{ route('user.switch') }}" method="POST" class="fs-actor">
                    @csrf
                    <span class="badge bg-dark d-none d-md-inline" title="Current simulated active user for testing F6-F10 rules">
                        Actor
                    </span>
                    <select name="user_id" class="form-select form-select-sm border-0 bg-transparent py-0 pe-4" onchange="this.form.submit()" style="max-width: 185px;" title="Switch actor to test assignee vs reviewer rules">
                        @foreach($allUsers as $u)
                            <option value="{{ $u->id }}" {{ $currentUser && $currentUser->id === $u->id ? 'selected' : '' }}>
                                {{ $u->name }} ({{ ucfirst($u->role) }})
                            </option>
                        @endforeach
                    </select>
                </form>
            </div>
        </div>
    </nav>
</header>

<main id="main" class="py-4">
    <div class="container">
        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <strong>Success:</strong> {{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <strong>Rule Enforced:</strong> {{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        @if(session('info'))
            <div class="alert alert-info alert-dismissible fade show" role="alert">
                {{ session('info') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        @if($errors->any())
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <ul class="mb-0">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        @yield('content')
    </div>
</main>

<footer class="fs-footer">
    <div class="container d-flex flex-wrap justify-content-between align-items-center">
        <span><strong>FairShare</strong> &mdash; Group Project Contribution and Fairness Tracker (CSE470)</span>
        <span>Built with <strong>Laravel 12 MVC</strong> &amp; Bootstrap 5</span>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="{{ asset('js/main.js') }}"></script>
@stack('scripts')
</body>
</html>
