<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RatingFlag extends Model
{
    use HasFactory;

    protected $table = 'rating_flags';

    public const TYPE_UNIFORM = 'uniform_scoring';
    public const TYPE_RECIPROCAL = 'reciprocal_inflation';
    public const TYPE_OUTLIER = 'extreme_outlier';
    public const TYPE_ML_ANOMALY = 'ml_anomaly';

    public const TYPE_LABELS = [
        self::TYPE_UNIFORM => 'Uniform Scoring',
        self::TYPE_RECIPROCAL => 'Reciprocal Inflation',
        self::TYPE_OUTLIER => 'Extreme Outlier',
        self::TYPE_ML_ANOMALY => 'ML Anomaly',
    ];

    public const SEVERITY_LOW = 'low';
    public const SEVERITY_MEDIUM = 'medium';
    public const SEVERITY_HIGH = 'high';

    public const DOWNWEIGHT_MULTIPLIERS = [
        self::SEVERITY_LOW => 0.70,
        self::SEVERITY_MEDIUM => 0.50,
        self::SEVERITY_HIGH => 0.25,
    ];

    protected $fillable = [
        'round_id',
        'rater_id',
        'flag_type',
        'anomaly_score',
        'severity',
        'flag_details',
        'is_reviewed',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'anomaly_score' => 'float',
            'flag_details' => 'array',
            'is_reviewed' => 'boolean',
            'reviewed_at' => 'datetime',
        ];
    }

    public function round(): BelongsTo
    {
        return $this->belongsTo(PeerRound::class, 'round_id');
    }

    public function rater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rater_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * Weight multiplier applied to a flagged rater's submissions in F18 fairness calculation.
     */
    public static function multiplierForSeverity(?string $severity): float
    {
        if ($severity === null) {
            return 1.0;
        }

        return self::DOWNWEIGHT_MULTIPLIERS[strtolower($severity)] ?? 0.50;
    }

    /**
     * Given multiple flags for the same rater, return the lowest (strictest) weight multiplier.
     */
    public static function combinedMultiplier(iterable $flags): float
    {
        $multiplier = 1.0;
        foreach ($flags as $flag) {
            $sev = is_object($flag) ? ($flag->severity ?? null) : ($flag['severity'] ?? null);
            $m = self::multiplierForSeverity($sev);
            if ($m < $multiplier) {
                $multiplier = $m;
            }
        }

        return $multiplier;
    }

    public function typeLabel(): string
    {
        return self::TYPE_LABELS[$this->flag_type] ?? ucfirst(str_replace('_', ' ', (string) $this->flag_type));
    }
}
