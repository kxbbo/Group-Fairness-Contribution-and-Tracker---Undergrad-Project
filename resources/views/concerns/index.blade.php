@extends('layouts.app')

@section('title', 'F19: Confidential Student Concerns — FairShare')

@section('content')
<div class="row align-items-center mb-4">
    <div class="col-md-8">
        <h1 class="h2 mb-1">Confidential Student Concerns</h1>
        <p class="text-muted mb-0">
            <strong>Feature 19 (Member 4):</strong> Private communication channel between individual students and instructors. Concerns are strictly visible only to the author and course instructor.
        </p>
    </div>
    <div class="col-md-4 text-md-end mt-3 mt-md-0">
        <a href="{{ route('reports.index') }}" class="btn btn-outline-dark btn-sm">&larr; Back to F20 Reports</a>
    </div>
</div>

@if(!$isInstructor)
    <!-- Student Submission Card -->
    <div class="card shadow-sm border-primary mb-4">
        <div class="card-header bg-primary text-white">
            <strong>Raise a Confidential Concern to Your Instructor</strong>
            <span class="badge bg-light text-primary ms-2">Private &bull; Hidden from Teammates</span>
        </div>
        <div class="card-body">
            @if($teams->isEmpty())
                <div class="alert alert-warning mb-0">
                    You must belong to a team before raising a confidential concern.
                </div>
            @else
                <form action="{{ route('concerns.store') }}" method="POST">
                    @csrf
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Team</label>
                            <select name="team_id" class="form-select form-select-sm" required>
                                @foreach($teams as $t)
                                    <option value="{{ $t->id }}">{{ $t->name }} ({{ $t->course->code ?? 'Course #' . $t->course_id }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label small fw-bold">Subject</label>
                            <input type="text" name="subject" class="form-control form-control-sm" placeholder="e.g. Uncredited handover or unresponsive teammate" maxlength="255" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">Detailed Message (Visible Only to Instructor)</label>
                            <textarea name="message" class="form-control form-control-sm" rows="3" placeholder="Explain your concern clearly with specific task or sprint context..." required></textarea>
                        </div>
                        <div class="col-12 text-end">
                            <button type="submit" class="btn btn-primary btn-sm px-4">Submit Private Concern</button>
                        </div>
                    </div>
                </form>
            @endif
        </div>
    </div>
@endif

<!-- Concerns Status Filter -->
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div class="btn-group btn-group-sm" role="group">
        <a href="{{ route('concerns.index') }}" class="btn btn-{{ $statusFilter === '' ? 'dark' : 'outline-dark' }}">All</a>
        @foreach($statuses as $stKey => $stLabel)
            <a href="{{ route('concerns.index', ['status' => $stKey]) }}" class="btn btn-{{ $statusFilter === $stKey ? 'primary' : 'outline-primary' }}">
                {{ $stLabel }}
            </a>
        @endforeach
    </div>
    <small class="text-muted">
        @if($isInstructor)
            Instructor Queue &bull; Viewing all student concerns
        @else
            Showing only concerns authored by <strong>{{ $activeUser->name }}</strong>
        @endif
    </small>
</div>

<!-- Concerns List -->
<div class="row g-3">
    @forelse($concerns as $concern)
        @php
            $cBadge = $concern->status === 'resolved' ? 'success' : ($concern->status === 'under_review' ? 'info text-dark' : ($concern->status === 'dismissed' ? 'secondary' : 'warning text-dark'));
        @endphp
        <div class="col-12">
            <div class="card shadow-sm">
                <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <span class="badge bg-{{ $cBadge }} text-uppercase me-2">{{ $statuses[$concern->status] ?? $concern->status }}</span>
                        <strong>{{ $concern->subject }}</strong>
                        <span class="text-muted small ms-2">({{ $concern->team->name ?? 'Team #' . $concern->team_id }})</span>
                    </div>
                    <small class="text-muted">
                        Author: <strong>{{ $concern->user->name ?? 'Student #' . $concern->user_id }}</strong>
                    </small>
                </div>
                <div class="card-body">
                    <p class="mb-3">{{ $concern->message }}</p>

                    @if($concern->instructor_response)
                        <div class="alert alert-light border mb-0">
                            <div class="small fw-bold text-primary mb-1">
                                Instructor Response ({{ $concern->responder->name ?? 'Instructor' }}):
                            </div>
                            <div>{{ $concern->instructor_response }}</div>
                        </div>
                    @elseif(!$isInstructor)
                        <div class="small text-muted">Awaiting instructor review.</div>
                    @endif

                    @if($isInstructor)
                        <form action="{{ route('concerns.respond', $concern->id) }}" method="POST" class="mt-3 pt-3 border-top">
                            @csrf
                            <div class="row g-2 align-items-end">
                                <div class="col-md-3">
                                    <label class="form-label small fw-bold mb-1">Status</label>
                                    <select name="status" class="form-select form-select-sm" required>
                                        @foreach($statuses as $stKey => $stLabel)
                                            <option value="{{ $stKey }}" {{ $concern->status === $stKey ? 'selected' : '' }}>{{ $stLabel }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-7">
                                    <label class="form-label small fw-bold mb-1">Instructor Response</label>
                                    <input type="text" name="instructor_response" class="form-control form-control-sm" value="{{ $concern->instructor_response ?? '' }}" placeholder="Write confidential reply to student..." required>
                                </div>
                                <div class="col-md-2">
                                    <button type="submit" class="btn btn-success btn-sm w-100">Respond</button>
                                </div>
                            </div>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    @empty
        <div class="col-12">
            <div class="alert alert-secondary">No concerns recorded under this view.</div>
        </div>
    @endforelse
</div>
@endsection
