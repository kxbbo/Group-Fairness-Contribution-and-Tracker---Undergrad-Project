<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Charter;
use App\Models\CharterAcceptance;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** F3: Digital Team Charter - business rules. */
class CharterService
{
    /** Create or edit the charter. Every real edit makes a new version, which resets acceptances. */
    public function save(Team $team, array $data, User $actor): Charter
    {
        $this->requireMember($team, $actor);

        return DB::transaction(function () use ($team, $data, $actor) {
            Team::whereKey($team->id)->lockForUpdate()->firstOrFail();

            $charter = Charter::where('team_id', $team->id)->first();

            if (!$charter) {
                $charter = Charter::create($data + ['team_id' => $team->id, 'version' => 1, 'is_fully_accepted' => false]);
                $this->audit('charter_created', $charter, $actor);

                return $charter;
            }

            $this->syncFullAcceptance($charter);

            if ($charter->is_fully_accepted) {
                throw new DomainException('Everyone has accepted this charter, so it can no longer be edited.');
            }

            $charter->fill($data);

            if ($charter->isDirty()) {
                // old acceptance rows stay as history; they belong to the old version
                $charter->version++;
                $charter->save();
                $this->audit('charter_edited', $charter, $actor);
            }

            return $charter;
        });
    }

    /** $version is the version the student was reading when they pressed Accept. */
    public function accept(Team $team, int $version, User $actor, ?string $ip = null): void
    {
        $this->requireMember($team, $actor);

        DB::transaction(function () use ($team, $version, $actor, $ip) {
            Team::whereKey($team->id)->lockForUpdate()->firstOrFail();

            $charter = Charter::where('team_id', $team->id)->first();

            if (!$charter) {
                throw new DomainException('This team has no charter yet.');
            }
            if ($charter->version !== $version) {
                throw new DomainException('The charter changed while you were reading. Read the new version first.');
            }

            CharterAcceptance::firstOrCreate(
                ['charter_id' => $charter->id, 'user_id' => $actor->id, 'charter_version' => $version],
                ['accepted_at' => now(), 'ip_address' => $ip]
            );

            $this->audit('charter_accepted', $charter, $actor);
            $this->syncFullAcceptance($charter);
        });
    }

    /** Active members who have NOT accepted the current version. */
    public function pendingMembers(Team $team, Charter $charter): Collection
    {
        $accepted = $charter->acceptances()->where('charter_version', $charter->version)->pluck('user_id');

        return User::whereIn('id', $this->activeMemberIds($team->id))
            ->whereNotIn('id', $accepted)
            ->orderBy('name')
            ->get();
    }

    /** Mark the charter final once every active member accepted. It never goes back to editable. */
    public function syncFullAcceptance(Charter $charter): void
    {
        if ($charter->is_fully_accepted) {
            return;
        }

        $team = $charter->team;

        if ($this->activeMemberIds($team->id)->isNotEmpty() && $this->pendingMembers($team, $charter)->isEmpty()) {
            $charter->update(['is_fully_accepted' => true]);
        }
    }

    public function isMember(Team $team, User $user): bool
    {
        return $this->activeMemberIds($team->id)->contains($user->id);
    }

    private function activeMemberIds(int $teamId): Collection
    {
        return TeamMember::where('team_id', $teamId)->whereNull('left_at')->pluck('user_id');
    }

    private function requireMember(Team $team, User $user): void
    {
        if (!$this->isMember($team, $user)) {
            throw new DomainException('Only current members of this team can do this.');
        }
    }

    private function audit(string $action, Charter $charter, User $actor): void
    {
        AuditLog::create([
            'actor_id'    => $actor->id,
            'action'      => $action,
            'entity_type' => 'Charter',
            'entity_id'   => $charter->id,
            'new_values'  => json_encode(['team_id' => $charter->team_id, 'version' => $charter->version]),
            'ip_address'  => request()->ip(),
            'user_agent'  => substr((string) request()->userAgent(), 0, 255),
        ]);
    }
}
