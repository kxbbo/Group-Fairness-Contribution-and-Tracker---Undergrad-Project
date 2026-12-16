<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Meeting extends Model
{
    use HasFactory;

    protected $fillable = [
        'team_id',
        'title',
        'agenda',
        'minutes',
        'check_in_code',
        'code_expires_at',
        'starts_at',
        'ends_at',
    ];

    protected function casts(): array
    {
        return [
            'code_expires_at' => 'datetime',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(MeetingAttendance::class);
    }

    public function actionItems(): HasMany
    {
        return $this->hasMany(MeetingActionItem::class);
    }

    public function rotateCheckInCode(?int $minutes = 60): string
    {
        $code = strtoupper(bin2hex(random_bytes(3)));
        $this->check_in_code = $code;
        $this->code_expires_at = now()->addMinutes($minutes);
        $this->save();

        return $code;
    }

    public function isCheckInCodeValid(string $code): bool
    {
        $expiresAt = is_string($this->code_expires_at)
            ? strtotime($this->code_expires_at)
            : strtotime((string) $this->code_expires_at);

        return hash_equals((string) $this->check_in_code, strtoupper(trim($code)))
            && $expiresAt !== false
            && $expiresAt >= time();
    }
}
