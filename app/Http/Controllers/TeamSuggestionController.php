<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\User;
use App\Services\TeamSuggestionService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** F4: instructor generates, adjusts and accepts team suggestions. */
class TeamSuggestionController extends Controller
{
    public function __construct(private TeamSuggestionService $suggestions)
    {
    }

    public function index(Request $request): View
    {
        $this->instructor();

        $courses = Course::orderBy('code')->get();
        $course = $courses->firstWhere('id', (int) $request->query('course_id')) ?? $courses->first();
        $students = $course ? $this->suggestions->availableStudents($course) : collect();
        $groups = $course ? session("suggestion.{$course->id}", []) : [];

        $byId = $students->keyBy('id');
        $totalSkills = count($this->suggestions->skillsOf($students));

        // drop a saved preview if students joined or left since it was made
        $ids = collect($groups)->flatten()->sort()->values()->all();
        if ($ids !== $byId->keys()->sort()->values()->all()) {
            $groups = [];
        }

        $scores = array_map(fn ($g) => $this->suggestions->score($g, $byId, $totalSkills), $groups);

        return view('suggestions.index', compact('courses', 'course', 'students', 'groups', 'scores', 'byId'));
    }

    public function generate(Request $request): RedirectResponse
    {
        $this->instructor();
        $course = $this->course($request);

        try {
            session(["suggestion.{$course->id}" => $this->suggestions->suggest($course)]);
        } catch (DomainException $e) {
            return $this->back($course)->with('error', $e->getMessage());
        }

        return $this->back($course);
    }

    /** Instructor moved students between teams with the dropdowns. */
    public function adjust(Request $request): RedirectResponse
    {
        $this->instructor();
        $course = $this->course($request);
        $groups = $this->groupsFrom($request);
        session(["suggestion.{$course->id}" => $groups]);

        try {
            $this->suggestions->checkSizes($course, $groups);
        } catch (DomainException $e) {
            return $this->back($course)->with('error', $e->getMessage());
        }

        return $this->back($course)->with('success', 'Preview updated.');
    }

    public function accept(Request $request): RedirectResponse
    {
        $instructor = $this->instructor();
        $course = $this->course($request);
        $groups = $this->groupsFrom($request);
        session(["suggestion.{$course->id}" => $groups]);

        try {
            $count = $this->suggestions->accept($course, $groups, $instructor);
        } catch (DomainException $e) {
            return $this->back($course)->with('error', $e->getMessage());
        }

        session()->forget("suggestion.{$course->id}");

        return redirect()->route('teams.index')->with('success', "{$count} team(s) created.");
    }

    /** Form sends assignment[user_id] = team number. */
    private function groupsFrom(Request $request): array
    {
        $data = $request->validate([
            'assignment'   => ['required', 'array'],
            'assignment.*' => ['required', 'integer', 'min:1'],
        ]);

        $groups = [];
        foreach ($data['assignment'] as $userId => $number) {
            $groups[(int) $number][] = (int) $userId;
        }
        ksort($groups);

        return array_values($groups);
    }

    private function course(Request $request): Course
    {
        $request->validate(['course_id' => ['required', 'integer', 'exists:courses,id']]);

        return Course::findOrFail($request->input('course_id'));
    }

    private function back(Course $course): RedirectResponse
    {
        return redirect()->route('suggestions.index', ['course_id' => $course->id]);
    }

    private function instructor(): User
    {
        $user = User::find((int) session('active_user_id', 1));
        abort_unless($user && in_array($user->role, ['instructor', 'admin'], true), 403, 'Instructor only. Switch the Actor.');

        return $user;
    }
}
