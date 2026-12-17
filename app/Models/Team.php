<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Team extends Model
{
    use HasFactory;

    protected $fillable = [
        'course_id',
        'name',
        'invite_code',
        'leader_id',
        'locked',
        'locked_at',
    ];

    protected function casts(): array
    {
        return [
            'locked' => 'boolean',
            'locked_at' => 'datetime',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function leader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'leader_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'team_members')
            ->withPivot('role_title', 'joined_at', 'left_at')
            ->wherePivotNull('left_at')
            ->withTimestamps();
    }

    public function allMembers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'team_members')
            ->withPivot('role_title', 'joined_at', 'left_at')
            ->withTimestamps();
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function meetings(): HasMany
    {
        return $this->hasMany(Meeting::class);
    }

    // ---- F2: Team Formation and Management ----

    /** Every membership row of this team (current members AND people who left or were transferred). */
    public function memberRecords(): HasMany
    {
        return $this->hasMany(TeamMember::class);
    }

    /** How many people are in the team right now (left_at is empty). */
    public function activeMemberCount(): int
    {
        return $this->memberRecords()->whereNull('left_at')->count();
    }

    /**
     * A team is locked when the instructor locked it, OR when the chosen
     * lock date has already passed. A locked team rejects joins and transfers.
     */
    public function isLocked(): bool
    {
        return $this->locked || ($this->locked_at !== null && $this->locked_at->isPast());
    }
}
