@extends('layouts.app')

@section('title', 'My Skills — F4 | FairShare')

@section('content')
<h1 class="h2 mb-1">Skills and availability</h1>
<p class="text-muted">{{ $user->name }}</p>

<form method="POST" action="{{ route('skills.update') }}" class="card shadow-sm border-0 bg-white">
    <div class="card-body">
        @csrf
        <div class="mb-3">
            <label class="form-label" for="skills">Skills (separate with commas)</label>
            <input class="form-control" name="skills" id="skills" required
                   value="{{ old('skills', implode(', ', $user->skills ?? [])) }}">
        </div>
        <p class="mb-2">Free time, e.g. <code>10:00-14:00, 16:00-18:00</code>. Leave empty if not free.</p>
        @foreach($days as $day)
            <div class="row mb-2 align-items-center">
                <label class="col-sm-2 col-form-label" for="{{ $day }}">{{ ucfirst($day) }}</label>
                <div class="col-sm-6">
                    <input class="form-control" name="availability[{{ $day }}]" id="{{ $day }}"
                           value="{{ old("availability.$day", implode(', ', $user->availability[$day] ?? [])) }}">
                </div>
            </div>
        @endforeach
        <button type="submit" class="btn btn-primary mt-2">Save</button>
    </div>
</form>
@endsection
