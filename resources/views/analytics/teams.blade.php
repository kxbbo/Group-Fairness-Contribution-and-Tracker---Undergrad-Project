@extends('layouts.app')

@section('title', 'F14: Contribution Analytics')

@section('content')
<div class="mb-4">
    <h1 class="h3 mb-1">F14: Contribution Analytics</h1>
    <p class="text-muted mb-0">Compare verified contribution activity for your teams.</p>
</div>

<div class="row g-3">
    @forelse($teams as $team)
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-body">
                    <h2 class="h5">{{ $team->name }}</h2>
                    <p class="text-muted">{{ $team->course->code ?? 'Course' }} &middot; {{ $team->members->count() }} members</p>
                    <a class="btn btn-primary" href="{{ route('analytics.show', $team->id) }}">View Analytics</a>
                </div>
            </div>
        </div>
    @empty
        <div class="col-12"><div class="alert alert-info">No analytics are available for your teams.</div></div>
    @endforelse
</div>
@endsection
