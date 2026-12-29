<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * F19: Confidential Student Concerns
 * Visible strictly to the concern author and course instructors/admins.
 */
class Concern extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_UNDER_REVIEW = 'under_review';
    public const STATUS_RESOLVED = 'resolved';
    public const STATUS_DISMISSED = 'dismissed';

    public const STATUSES = [
        self::STATUS_PENDING => 'Pending',
        self::STATUS_UNDER_REVIEW => 'Under Review',
        self::STATUS_RESOLVED => 'Resolved',
        self::STATUS_DISMISSED => 'Dismissed',
    ];

    protected $table = 'concerns';

    protected $fillable = [
        'user_id',
        'team_id',
        'subject',
        'message',
        'status',
        'instructor_response',
        'responded_by',
        'responded_at',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'team_id' => 'integer',
            'responded_by' => 'integer',
            'responded_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'team_id');
    }

    public function responder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responded_by');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function badgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_RESOLVED => 'success',
            self::STATUS_UNDER_REVIEW => 'info text-dark',
            self::STATUS_DISMISSED => 'secondary',
            default => 'warning text-dark',
        };
    }
}
