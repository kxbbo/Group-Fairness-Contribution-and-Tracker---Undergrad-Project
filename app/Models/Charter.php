<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** F3: one charter per team. */
class Charter extends Model
{
    protected $fillable = [
        'team_id',
        'roles_description',
        'meeting_times',
        'late_policy',
        'version',
        'is_fully_accepted',
    ];

    protected function casts(): array
    {
        return ['version' => 'integer', 'is_fully_accepted' => 'boolean'];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function acceptances(): HasMany
    {
        return $this->hasMany(CharterAcceptance::class);
    }
}
