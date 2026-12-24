<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * F18: Explainable Fairness Score Snapshot
 * Stores normalized component scores (0-100), plausibility deductions,
 * full mathematical JSON breakdown, and weighted total fairness score.
 */
class FairnessScore extends Model
{
    use HasFactory;

    protected $table = 'fairness_scores';

    protected $fillable = [
        'user_id',
        'team_id',
        'task_score',
        'peer_score',
        'hours_score',
        'evidence_score',
        'attendance_score',
        'plausibility_deduction',
        'components_breakdown',
        'total_fairness_score',
        'computed_at',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'team_id' => 'integer',
            'task_score' => 'float',
            'peer_score' => 'float',
            'hours_score' => 'float',
            'evidence_score' => 'float',
            'attendance_score' => 'float',
            'plausibility_deduction' => 'float',
            'components_breakdown' => 'array',
            'total_fairness_score' => 'float',
            'computed_at' => 'datetime',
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
}
