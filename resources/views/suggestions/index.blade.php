@extends('layouts.app')

@section('title', 'Team Suggestions — F4 | FairShare')

@section('content')
<h1 class="h2 mb-3">Skill-based team suggestion</h1>

@if(!$course)
    <div class="alert alert-info">Create a course first.</div>
@else
    <form method="GET" action="{{ route('suggestions.index') }}" class="mb-3" style="max-width: 420px">
        <select name="course_id" class="form-select" onchange="this.form.submit()">
            @foreach($courses as $c)
                <option value="{{ $c->id }}" @selected($c->id === $course->id)>{{ $c->code }} — {{ $c->title }}</option>
            @endforeach
        </select>
    </form>

    <p>{{ $students->count() }} student(s) without a team. Allowed team size: {{ $course->team_size_min }} to {{ $course->team_size_max }}.</p>

    <form method="POST" action="{{ route('suggestions.generate') }}" class="mb-4">
        @csrf
        <input type="hidden" name="course_id" value="{{ $course->id }}">
        <button type="submit" class="btn btn-primary" @disabled($students->isEmpty())>
            {{ $groups ? 'Regenerate' : 'Suggest teams' }}
        </button>
    </form>

    @if($groups)
    <form method="POST" action="{{ route('suggestions.adjust') }}">
        @csrf
        <input type="hidden" name="course_id" value="{{ $course->id }}">
        <div class="row g-3 mb-3">
            @foreach($groups as $index => $ids)
                <div class="col-md-6"><div class="card shadow-sm border-0 bg-white h-100"><div class="card-body">
                    <h2 class="h5 mb-1">Suggested team {{ $index + 1 }} &middot; score {{ $scores[$index]['total'] }}</h2>
                    <p class="small text-muted">
                        Skill coverage {{ $scores[$index]['coverage'] }}% &middot; time overlap {{ $scores[$index]['overlap'] }}%<br>
                        {{ implode(', ', $scores[$index]['skills']) ?: 'No skills entered' }}
                    </p>
                    @foreach($ids as $id)
                        <div class="d-flex justify-content-between align-items-center mb-2 gap-2">
                            <span>{{ $byId[$id]->name }}</span>
                            <select name="assignment[{{ $id }}]" class="form-select form-select-sm w-auto">
                                @for($n = 1; $n <= count($groups); $n++)
                                    <option value="{{ $n }}" @selected($n === $index + 1)>Team {{ $n }}</option>
                                @endfor
                            </select>
                        </div>
                    @endforeach
                </div></div></div>
            @endforeach
        </div>
        <button type="submit" class="btn btn-outline-primary">Update preview</button>
        <button type="submit" class="btn btn-success" formaction="{{ route('suggestions.accept') }}">Accept and create teams</button>
    </form>
    @endif
@endif
@endsection
