<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * F4: Skill-Based Team Suggestion.
 *
 * Team score (0-100) = 60% skill coverage + 40% availability overlap.
 * Search: random split, then keep swapping two students while the total score improves.
 */
class TeamSuggestionService
{
    private const SKILL_WEIGHT = 60;
    private const TIME_WEIGHT = 40;
    private const FULL_OVERLAP_MINUTES = 240; // 4 shared hours a week per pair = full marks
    private const ATTEMPTS = 8;

    public function __construct(private TeamService $teams)
    {
    }

    /** Students who are not in any team of this course. */
    public function availableStudents(Course $course): Collection
    {
        $busy = TeamMember::whereNull('left_at')
            ->whereHas('team', fn ($q) => $q->where('course_id', $course->id))
            ->pluck('user_id');

        return User::where('role', 'student')->whereNotIn('id', $busy)->orderBy('name')->get();
    }

    /** Team sizes that add up to $count and stay inside min..max. */
    public function teamSizes(int $count, int $min, int $max): array
    {
        $fewest = (int) ceil($count / $max);
        $most = intdiv($count, $min);

        if ($count < 1 || $fewest > $most) {
            throw new DomainException("{$count} student(s) cannot be split into teams of {$min} to {$max}. Assign them manually.");
        }

        $preferred = (int) round($count / (($min + $max) / 2));
        $teams = max($fewest, min($most, $preferred));

        $sizes = array_fill(0, $teams, intdiv($count, $teams));
        for ($i = 0; $i < $count % $teams; $i++) {
            $sizes[$i]++;
        }

        return $sizes;
    }

    /** Returns a list of teams, each a list of user ids. */
    public function suggest(Course $course): array
    {
        $students = $this->availableStudents($course);
        $sizes = $this->teamSizes($students->count(), $course->team_size_min, $course->team_size_max);
        $byId = $students->keyBy('id');
        $totalSkills = count($this->skillsOf($students));

        $best = [];
        $bestScore = -1;

        for ($attempt = 0; $attempt < self::ATTEMPTS; $attempt++) {
            $ids = $students->pluck('id')->shuffle()->values()->all();

            $groups = [];
            foreach ($sizes as $size) {
                $groups[] = array_splice($ids, 0, $size);
            }

            $groups = $this->improve($groups, $byId, $totalSkills);
            $score = array_sum(array_map(fn ($g) => $this->score($g, $byId, $totalSkills)['total'], $groups));

            if ($score > $bestScore) {
                [$best, $bestScore] = [$groups, $score];
            }
        }

        return $best;
    }

    /** Score of one group, used by the search and shown on the page. */
    public function score(array $ids, Collection $byId, int $totalSkills): array
    {
        $members = collect($ids)->map(fn ($id) => $byId[$id]);
        $skills = $this->skillsOf($members);
        $coverage = $totalSkills > 0 ? count($skills) / $totalSkills : 0;

        $pairScores = [];
        $list = $members->values();
        for ($i = 0; $i < $list->count(); $i++) {
            for ($j = $i + 1; $j < $list->count(); $j++) {
                $minutes = $this->overlapMinutes($list[$i]->availability ?? [], $list[$j]->availability ?? []);
                $pairScores[] = min(1, $minutes / self::FULL_OVERLAP_MINUTES);
            }
        }
        $overlap = $pairScores ? array_sum($pairScores) / count($pairScores) : 0;

        return [
            'total'    => round(self::SKILL_WEIGHT * $coverage + self::TIME_WEIGHT * $overlap, 1),
            'coverage' => (int) round($coverage * 100),
            'overlap'  => (int) round($overlap * 100),
            'skills'   => $skills,
        ];
    }

    /** Unique skills (lower case) of a group of students. */
    public function skillsOf(Collection $students): array
    {
        return $students->flatMap(fn ($s) => $s->skills ?? [])
            ->map(fn ($skill) => strtolower(trim($skill)))
            ->filter()->unique()->sort()->values()->all();
    }

    /** Check the instructor's (possibly edited) grouping, then create the teams. */
    public function accept(Course $course, array $groups, User $instructor): int
    {
        $expected = $this->availableStudents($course)->pluck('id')->sort()->values()->all();
        $given = collect($groups)->flatten()->map(fn ($id) => (int) $id)->sort()->values()->all();

        if ($given !== array_map('intval', $expected)) {
            throw new DomainException('The student list changed. Generate the suggestion again.');
        }

        $this->checkSizes($course, $groups);

        DB::transaction(function () use ($course, $groups, $instructor) {
            $number = 1;

            foreach ($groups as $ids) {
                while (Team::where('course_id', $course->id)->where('name', "Team {$number}")->exists()) {
                    $number++;
                }

                // reuse F2, so invite codes, join rules and audit rows work the same way
                $team = $this->teams->createTeam($course, "Team {$number}", $instructor);

                foreach ($ids as $id) {
                    $this->teams->assignMember($team, User::findOrFail($id), $instructor);
                }
            }
        });

        return count($groups);
    }

    public function checkSizes(Course $course, array $groups): void
    {
        foreach (array_values($groups) as $index => $ids) {
            $size = count($ids);

            if ($size < $course->team_size_min || $size > $course->team_size_max) {
                $number = $index + 1;
                throw new DomainException("Team {$number} has {$size} student(s). Allowed: {$course->team_size_min} to {$course->team_size_max}.");
            }
        }
    }

    /** Swap students between teams as long as the total score goes up. */
    private function improve(array $groups, Collection $byId, int $totalSkills): array
    {
        $score = fn (array $g) => $this->score($g, $byId, $totalSkills)['total'];

        do {
            $improved = false;

            for ($a = 0; $a < count($groups); $a++) {
                for ($b = $a + 1; $b < count($groups); $b++) {
                    for ($i = 0; $i < count($groups[$a]); $i++) {
                        for ($j = 0; $j < count($groups[$b]); $j++) {
                            $newA = $groups[$a];
                            $newB = $groups[$b];
                            [$newA[$i], $newB[$j]] = [$newB[$j], $newA[$i]];

                            if ($score($newA) + $score($newB) > $score($groups[$a]) + $score($groups[$b]) + 0.001) {
                                $groups[$a] = $newA;
                                $groups[$b] = $newB;
                                $improved = true;
                            }
                        }
                    }
                }
            }
        } while ($improved);

        return $groups;
    }

    /** Availability format: {"monday": ["10:00-14:00"], ...} */
    private function overlapMinutes(array $first, array $second): int
    {
        $total = 0;

        foreach ($first as $day => $ranges) {
            foreach ($ranges as $x) {
                foreach ($second[$day] ?? [] as $y) {
                    [$xStart, $xEnd] = $this->minutes($x);
                    [$yStart, $yEnd] = $this->minutes($y);
                    $total += max(0, min($xEnd, $yEnd) - max($xStart, $yStart));
                }
            }
        }

        return $total;
    }

    private function minutes(string $range): array
    {
        return array_map(function ($time) {
            [$hour, $minute] = explode(':', $time);

            return (int) $hour * 60 + (int) $minute;
        }, explode('-', $range));
    }
}
