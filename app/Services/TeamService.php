<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * F2: Team Formation and Management - business rules.
 *
 * The controller only receives the request and calls these methods.
 * Every rule that can fail throws a DomainException with a clear message,
 * and the controller shows that message to the user.
 */
class TeamService
{
    /** Instructor creates an empty team with a fresh invite code. */
    public function createTeam(Course $course, string $name, User $actor): Team
    {
        $this->requireInstructor($actor);

        $team = Team::create([
            'course_id'   => $course->id,
            'name'        => $name,
            'invite_code' => $this->uniqueInviteCode(),
            'locked'      => false,
        ]);

        $this->audit('team_created', $team->id, null, ['name' => $name, 'course_id' => $course->id], $actor);

        return $team;
    }

    /** Student joins a team with an invite code. */
    public function joinWithInviteCode(string $code, User $student): Team
    {
        $team = Team::where('invite_code', strtoupper(trim($code)))->first();

        if (!$team) {
            throw new DomainException('Invite code not found. Check the code and try again.');
        }
        if ($student->role !== 'student') {
            throw new DomainException('Only students can join a team with an invite code.');
        }

        $this->addMember($team, $student, $student, 'member_joined');

        return $team;
    }

    /** Instructor puts a student into a team. */
    public function assignMember(Team $team, User $student, User $instructor): void
    {
        $this->requireInstructor($instructor);

        if ($student->role !== 'student') {
            throw new DomainException('Only students can be added to a team.');
        }

        $this->addMember($team, $student, $instructor, 'member_assigned');
    }

    /** Instructor removes a member (the row is kept and marked as left, so history stays). */
    public function removeMember(Team $team, User $member, User $instructor): void
    {
        $this->requireInstructor($instructor);

        if ($team->isLocked()) {
            throw new DomainException("{$team->name} is locked. Members cannot be removed.");
        }

        DB::transaction(function () use ($team, $member, $instructor) {
            $record = $this->activeRecord($team->id, $member->id);

            if (!$record) {
                throw new DomainException("{$member->name} is not an active member of {$team->name}.");
            }

            $record->update(['left_at' => now()]);

            if ((int) $team->leader_id === (int) $member->id) {
                $team->update(['leader_id' => null]);
            }

            $this->audit('member_removed', $team->id, ['user_id' => $member->id], null, $instructor);
        });
    }

    /** Instructor chooses the team leader (must be an active member). */
    public function setLeader(Team $team, User $member, User $instructor): void
    {
        $this->requireInstructor($instructor);

        if (!$this->activeRecord($team->id, $member->id)) {
            throw new DomainException('The leader must be an active member of this team.');
        }

        $old = $team->leader_id;
        $team->update(['leader_id' => $member->id]);

        $this->audit('leader_set', $team->id, ['leader_id' => $old], ['leader_id' => $member->id], $instructor);
    }

    /**
     * Instructor moves a member from one team to another team of the SAME course.
     * The old row gets left_at, a new row is created, so the history shows both teams.
     */
    public function transferMember(Team $from, Team $to, User $member, User $instructor): void
    {
        $this->requireInstructor($instructor);

        if ($from->id === $to->id) {
            throw new DomainException('Choose a different team to transfer to.');
        }
        if ((int) $from->course_id !== (int) $to->course_id) {
            throw new DomainException('A member can only be transferred between teams of the same course.');
        }

        DB::transaction(function () use ($from, $to, $member, $instructor) {
            $from = Team::whereKey($from->id)->lockForUpdate()->firstOrFail();
            $to   = Team::whereKey($to->id)->lockForUpdate()->firstOrFail();

            if ($from->isLocked() || $to->isLocked()) {
                throw new DomainException('A locked team rejects transfers. Unlock the team first.');
            }

            $record = $this->activeRecord($from->id, $member->id);
            if (!$record) {
                throw new DomainException("{$member->name} is not an active member of {$from->name}.");
            }

            $max = (int) $to->course->team_size_max;
            if ($to->activeMemberCount() >= $max) {
                throw new DomainException("{$to->name} is full (maximum {$max} members).");
            }

            $record->update(['left_at' => now()]);

            TeamMember::create([
                'team_id'    => $to->id,
                'user_id'    => $member->id,
                'role_title' => 'Member',
                'joined_at'  => now(),
            ]);

            if ((int) $from->leader_id === (int) $member->id) {
                $from->update(['leader_id' => null]);
            }

            $this->audit(
                'member_transferred',
                $from->id,
                ['user_id' => $member->id, 'team' => $from->name],
                ['user_id' => $member->id, 'team' => $to->name],
                $instructor
            );
        });
    }

    /**
     * Lock membership. No date = lock now.
     * With a date = the team becomes locked automatically at the end of that day.
     */
    public function lock(Team $team, ?string $date, User $instructor): void
    {
        $this->requireInstructor($instructor);

        $old = ['locked' => $team->locked, 'locked_at' => $team->locked_at?->toDateTimeString()];

        if ($date === null || trim($date) === '') {
            $team->update(['locked' => true, 'locked_at' => now()]);
        } else {
            $when = Carbon::parse($date)->endOfDay();
            $team->update(['locked' => $when->isPast(), 'locked_at' => $when]);
        }

        $team->refresh();

        $this->audit('team_locked', $team->id, $old, ['locked' => $team->locked, 'locked_at' => $team->locked_at?->toDateTimeString()], $instructor);
    }

    public function unlock(Team $team, User $instructor): void
    {
        $this->requireInstructor($instructor);

        $old = ['locked' => $team->locked, 'locked_at' => $team->locked_at?->toDateTimeString()];

        $team->update(['locked' => false, 'locked_at' => null]);

        $this->audit('team_unlocked', $team->id, $old, ['locked' => false, 'locked_at' => null], $instructor);
    }

    // ------------------------------------------------------------------
    // helpers
    // ------------------------------------------------------------------

    /** Shared by "join with code" and "instructor assigns": all join rules live here. */
    private function addMember(Team $team, User $user, User $actor, string $auditAction): void
    {
        DB::transaction(function () use ($team, $user, $actor, $auditAction) {
            // lock the team row so two people cannot take the last free seat at the same time
            $team = Team::whereKey($team->id)->lockForUpdate()->firstOrFail();

            if ($team->isLocked()) {
                throw new DomainException("{$team->name} is locked. Nobody can join or be added.");
            }

            if ($this->activeTeamInCourse($team->course_id, $user->id)) {
                throw new DomainException("{$user->name} is already in a team for this course.");
            }

            $max = (int) $team->course->team_size_max;
            if ($team->activeMemberCount() >= $max) {
                throw new DomainException("{$team->name} is full (maximum {$max} members).");
            }

            TeamMember::create([
                'team_id'    => $team->id,
                'user_id'    => $user->id,
                'role_title' => 'Member',
                'joined_at'  => now(),
            ]);

            $this->audit($auditAction, $team->id, null, ['user_id' => $user->id], $actor);
        });
    }

    private function activeRecord(int $teamId, int $userId): ?TeamMember
    {
        return TeamMember::where('team_id', $teamId)
            ->where('user_id', $userId)
            ->whereNull('left_at')
            ->first();
    }

    private function activeTeamInCourse(int $courseId, int $userId): bool
    {
        return TeamMember::where('user_id', $userId)
            ->whereNull('left_at')
            ->whereHas('team', fn ($q) => $q->where('course_id', $courseId))
            ->exists();
    }

    private function uniqueInviteCode(): string
    {
        do {
            $code = Str::upper(Str::random(8));
        } while (Team::where('invite_code', $code)->exists());

        return $code;
    }

    private function requireInstructor(User $user): void
    {
        if (!in_array($user->role, ['instructor', 'admin'], true)) {
            throw new DomainException('Only an instructor can do this. Switch the Actor in the top menu.');
        }
    }

    /** Insert-only audit row (same pattern as F1). */
    private function audit(string $action, int $teamId, ?array $old, ?array $new, User $actor): void
    {
        AuditLog::create([
            'actor_id'    => $actor->id,
            'action'      => $action,
            'entity_type' => 'Team',
            'entity_id'   => $teamId,
            'old_values'  => $old === null ? null : json_encode($old),
            'new_values'  => $new === null ? null : json_encode($new),
            'ip_address'  => request()->ip(),
            'user_agent'  => substr((string) request()->userAgent(), 0, 255),
        ]);
    }
}
