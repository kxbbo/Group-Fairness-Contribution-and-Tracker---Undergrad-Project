<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** F4: a student enters skills and weekly availability. */
class SkillProfileController extends Controller
{
    private const DAYS = ['saturday', 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday'];

    public function edit(): View
    {
        return view('profile.skills', ['user' => $this->student(), 'days' => self::DAYS]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'skills'         => ['required', 'string', 'max:500'],
            'availability'   => ['array'],
            'availability.*' => ['nullable', 'string', 'max:100'],
        ]);

        $skills = collect(explode(',', $request->input('skills')))
            ->map(fn ($s) => trim($s))->filter()->unique(fn ($s) => strtolower($s))->values()->all();

        $availability = [];
        foreach (self::DAYS as $day) {
            $ranges = array_filter(array_map('trim', explode(',', (string) $request->input("availability.$day"))));

            foreach ($ranges as $range) {
                $time = '([01]\d|2[0-3]):[0-5]\d';
                [$from, $to] = array_pad(explode('-', $range), 2, '');

                if (!preg_match("/^{$time}-{$time}$/", $range) || $from >= $to) {
                    throw ValidationException::withMessages([
                        "availability.$day" => ucfirst($day) . ': write times like 10:00-14:00 (start before end).',
                    ]);
                }
                $availability[$day][] = $range;
            }
        }

        $this->student()->update(['skills' => $skills, 'availability' => $availability]);

        return redirect()->route('skills.edit')->with('success', 'Skills and availability saved.');
    }

    private function student(): User
    {
        $user = User::find((int) session('active_user_id', 1));
        abort_unless($user && $user->role === 'student', 403, 'Pick a student in the Actor menu.');

        return $user;
    }
}
