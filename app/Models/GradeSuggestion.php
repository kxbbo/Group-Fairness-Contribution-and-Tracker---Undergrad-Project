<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * F20: Grade-Adjustment Suggestion & Instructor Override
 */
class GradeSuggestion extends Model
{
    use HasFactory;

    protected $table = 'grade_suggestions';

    protected $fillable = [
        'user_id',
        'team_id',
        'course_id',
        'fairness_score_id',
        'suggested_factor',
        'final_factor',
        'is_overridden',
        'override_reason',
        'instructor_id',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'team_id' => 'integer',
            'course_id' => 'integer',
            'fairness_score_id' => 'integer',
            'suggested_factor' => 'float',
            'final_factor' => 'float',
            'is_overridden' => 'boolean',
            'instructor_id' => 'integer',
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

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id');
    }

    public function fairnessScore(): BelongsTo
    {
        return $this->belongsTo(FairnessScore::class, 'fairness_score_id');
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id');
    }
}
