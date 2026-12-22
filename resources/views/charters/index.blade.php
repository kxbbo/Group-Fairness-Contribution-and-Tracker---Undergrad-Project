@extends('layouts.app')

@section('title', 'Team Charters — F3 | FairShare')

@section('content')
<h1 class="h2 mb-4">Team Charters</h1>

<div class="card shadow-sm border-0 bg-white"><div class="card-body table-responsive">
    <table class="table align-middle mb-0">
        <thead class="table-light"><tr><th>Team</th><th>Course</th><th>Status</th><th>Not accepted yet</th><th></th></tr></thead>
        <tbody>
        @forelse($rows as $row)
            <tr>
                <td><strong>{{ $row['team']->name }}</strong></td>
                <td>{{ $row['team']->course->code }}</td>
                <td>
                    @if(!$row['charter'])
                        <span class="badge bg-secondary">No charter</span>
                    @elseif($row['charter']->is_fully_accepted)
                        <span class="badge bg-success">Fully accepted</span>
                    @else
                        <span class="badge bg-warning text-dark">Waiting</span>
                    @endif
                </td>
                <td>{{ $row['pending']->pluck('name')->join(', ') ?: '—' }}</td>
                <td><a href="{{ route('charters.show', $row['team']->id) }}" class="btn btn-sm btn-outline-dark">Open</a></td>
            </tr>
        @empty
            <tr><td colspan="5" class="text-muted text-center py-3">You are not in a team yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div></div>
@endsection
