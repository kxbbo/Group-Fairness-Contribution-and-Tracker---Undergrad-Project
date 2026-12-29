<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\FairnessScore;
use App\Models\GradeSuggestion;
use App\Models\Team;

/**
 * F20: Grade-Adjustment Suggestion Engine & Override Enforcement (Member 4)
 */
class GradeSuggestionService
{
    public const MIN_FACTOR = 0.70;
    public const MAX_FACTOR = 1.15;

    /**
     * Compute suggested contribution multiplier around 1.00 from F18 fairness score vs team average.
     */
    public function computeSuggestedFactor(float $memberScore, float $teamAverage): float
    {
        if ($teamAverage <= 0.0) {
            return 1.00;
        }

        $delta = ($memberScore - $teamAverage) * 0.005;
        $raw = 1.00 + $delta;
        return round(max(self::MIN_FACTOR, min(self::MAX_FACTOR, $raw)), 2);
    }

    /**
     * Sync or generate grade_suggestions rows for all members of a team from fresh F18 scores.
     *
     * @return array<int, array<string, mixed>>
     */
    public function syncForTeam(Team $team, ?int $actorId = null): array
    {
        $calculator = new FairnessCalculator();
        $fairnessRows = $calculator->calculateForTeam($team, true);

        if (empty($fairnessRows)) {
            return [];
        }

        $avgScore = array_sum(array_column($fairnessRows, 'total_fairness_score')) / count($fairnessRows);

        $existingRows = GradeSuggestion::where('team_id', '=', (int) $team->id)->get();
        $existingByUser = [];
        foreach ($existingRows as $row) {
            $existingByUser[(int) $row->user_id] = $row;
        }

        $synced = [];
        foreach ($fairnessRows as $fRow) {
            $uid = (int) $fRow['user_id'];
            /** @var FairnessScore|null $scoreRecord */
            $scoreRecord = $fRow['record'] ?? FairnessScore::where('team_id', '=', (int) $team->id)
                ->where('user_id', '=', $uid)
                ->orderByDesc('id')
                ->first();

            $suggested = $this->computeSuggestedFactor((float) $fRow['total_fairness_score'], $avgScore);
            $existing = $existingByUser[$uid] ?? null;

            if ($existing) {
                $updateAttrs = [
                    'course_id' => (int) $team->course_id,
                    'fairness_score_id' => $scoreRecord?->id,
                    'suggested_factor' => $suggested,
                ];
                if (!$existing->is_overridden) {
                    $updateAttrs['final_factor'] = $suggested;
                }
                if ($actorId !== null && !$existing->instructor_id) {
                    $updateAttrs['instructor_id'] = $actorId;
                }
                $existing->update($updateAttrs);
                $suggestionModel = $existing;
            } else {
                $suggestionModel = GradeSuggestion::create([
                    'user_id' => $uid,
                    'team_id' => (int) $team->id,
                    'course_id' => (int) $team->course_id,
                    'fairness_score_id' => $scoreRecord?->id,
                    'suggested_factor' => $suggested,
                    'final_factor' => $suggested,
                    'is_overridden' => false,
                    'override_reason' => null,
                    'instructor_id' => $actorId,
                ]);
            }

            $synced[] = [
                'fairness' => $fRow,
                'suggestion' => $suggestionModel,
            ];
        }

        return $synced;
    }

    /**
     * Save instructor decision (accept suggested factor or override with mandatory written reason).
     */
    public function saveDecision(
        GradeSuggestion $suggestion,
        float $finalFactor,
        ?string $overrideReason,
        int $instructorId
    ): GradeSuggestion {
        if ($finalFactor < 0.0 || $finalFactor > 1.50) {
            throw new \InvalidArgumentException('Final factor must be between 0.00 and 1.50.');
        }

        $roundedFinal = round($finalFactor, 2);
        $suggested = round((float) $suggestion->suggested_factor, 2);
        $isOverridden = abs($roundedFinal - $suggested) >= 0.005;
        $trimmedReason = trim((string) ($overrideReason ?? ''));

        // SRS F20 Acceptance Rule: An override without a written reason MUST be rejected.
        if ($isOverridden && $trimmedReason === '') {
            throw new \InvalidArgumentException(
                'A written override reason is mandatory whenever Final Factor differs from Suggested Factor.'
            );
        }

        $oldValues = [
            'final_factor' => (float) $suggestion->final_factor,
            'is_overridden' => (bool) $suggestion->is_overridden,
            'override_reason' => $suggestion->override_reason,
        ];

        $suggestion->update([
            'final_factor' => $roundedFinal,
            'is_overridden' => $isOverridden,
            'override_reason' => $isOverridden ? $trimmedReason : null,
            'instructor_id' => $instructorId,
        ]);

        try {
            AuditLog::create([
                'actor_id' => $instructorId,
                'action' => $isOverridden ? 'grade_factor_overridden' : 'grade_factor_accepted',
                'entity_type' => 'GradeSuggestion',
                'entity_id' => (int) $suggestion->id,
                'old_values' => json_encode($oldValues),
                'new_values' => json_encode([
                    'final_factor' => $roundedFinal,
                    'suggested_factor' => $suggested,
                    'is_overridden' => $isOverridden,
                    'override_reason' => $isOverridden ? $trimmedReason : null,
                ]),
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 255) : null,
            ]);
        } catch (\Throwable $e) {
            // Keep save resilient if audit_logs unavailable
        }

        return $suggestion;
    }
}
