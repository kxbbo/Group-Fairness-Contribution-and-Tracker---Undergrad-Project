<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Task extends Model
{
    use HasFactory;

    public const STATUS_TO_DO = 'to_do';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_IN_REVIEW = 'in_review';
    public const STATUS_DONE = 'done';

    public const STATUSES = [
        self::STATUS_TO_DO => 'To Do',
        self::STATUS_IN_PROGRESS => 'In Progress',
        self::STATUS_IN_REVIEW => 'In Review',
        self::STATUS_DONE => 'Done',
    ];

    protected $fillable = [
        'team_id',
        'milestone_id',
        'assignee_id',
        'title',
        'description',
        'difficulty_weight',
        'status',
        'due_date',
        'verified_by',
        'verified_at',
        'return_reason',
    ];

    protected function casts(): array
    {
        return [
            'difficulty_weight' => 'integer',
            'due_date' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function evidenceFiles(): HasMany
    {
        return $this->hasMany(EvidenceFile::class);
    }

    public function verifications(): HasMany
    {
        return $this->hasMany(TaskVerification::class, 'task_id');
    }

    public function contributionSplits(): HasMany
    {
        return $this->hasMany(ContributionSplit::class, 'task_id');
    }

    public function handovers(): HasMany
    {
        return $this->hasMany(TaskHandover::class, 'task_id');
    }

    /**
     * F10: Return eager-loaded handovers if available, else lazy-load.
     */
    private function loadedHandovers()
    {
        if (isset($this->relations['handovers'])) {
            return $this->relations['handovers'];
        }

        return $this->handovers;
    }

    /**
     * F10: Whether this task has any recorded handovers.
     */
    public function hasHandovers(): bool
    {
        return $this->loadedHandovers()->count() > 0;
    }

    /**
     * F10: Total percentage completed and credited to previous owners across handovers.
     */
    public function handedOverPercentTotal(): float
    {
        return round((float) $this->loadedHandovers()->sum('percent_done'), 2);
    }

    /**
     * F10: Remaining percentage available to the current owner (and future handovers).
     */
    public function remainingHandoverPercent(): float
    {
        return round(max(0.0, 100.0 - $this->handedOverPercentTotal()), 2);
    }

    /**
     * F10: Percentage share per member from recorded handovers and current ownership.
     *
     * @return array<int, float>
     */
    public function handoverPercentageAllocation(): array
    {
        $percentages = [];
        foreach ($this->loadedHandovers() as $handover) {
            $fromId = (int) $handover->from_user_id;
            $pct = round((float) $handover->percent_done, 2);
            $percentages[$fromId] = round(($percentages[$fromId] ?? 0.0) + $pct, 2);
        }

        $remaining = $this->remainingHandoverPercent();
        if ($this->assignee_id && $remaining > 0.0) {
            $ownerId = (int) $this->assignee_id;
            $percentages[$ownerId] = round(($percentages[$ownerId] ?? 0.0) + $remaining, 2);
        }

        return $percentages;
    }

    /**
     * F9: Return eager-loaded contribution splits if available, else lazy-load.
     */
    private function loadedContributionSplits()
    {
        if (isset($this->relations['contributionSplits'])) {
            return $this->relations['contributionSplits'];
        }

        return $this->contributionSplits;
    }

    /**
     * F9: Whether this task has a shared contribution split (2+ participants).
     */
    public function hasContributionSplit(): bool
    {
        return $this->loadedContributionSplits()->count() >= 2;
    }

    /**
     * F9: Total percentage declared across all split participants.
     */
    public function contributionSplitTotal(): float
    {
        return round((float) $this->loadedContributionSplits()->sum('declared_percent'), 2);
    }

    /**
     * F9: Whether the split has any disputed participant row or an invalid total.
     */
    public function hasDisputedSplit(): bool
    {
        $splits = $this->loadedContributionSplits();
        if ($splits->count() < 2) {
            return false;
        }

        foreach ($splits as $split) {
            if ($split->status === ContributionSplit::STATUS_DISPUTED) {
                return true;
            }
        }

        return abs($this->contributionSplitTotal() - 100.0) > 0.01;
    }

    /**
     * F9: A split counts only when all participants confirm and percentages total 100%.
     */
    public function isContributionSplitConfirmed(): bool
    {
        $splits = $this->loadedContributionSplits();
        if ($splits->count() < 2) {
            return false;
        }

        if (abs($this->contributionSplitTotal() - 100.0) > 0.01) {
            return false;
        }

        foreach ($splits as $split) {
            if ($split->status !== ContributionSplit::STATUS_CONFIRMED) {
                return false;
            }
        }

        return true;
    }

    /**
     * F9: Aggregate split status for display ('none', 'disputed', 'confirmed', 'pending').
     */
    public function contributionSplitStatus(): string
    {
        if (!$this->hasContributionSplit()) {
            return 'none';
        }
        if ($this->hasDisputedSplit()) {
            return ContributionSplit::STATUS_DISPUTED;
        }
        if ($this->isContributionSplitConfirmed()) {
            return ContributionSplit::STATUS_CONFIRMED;
        }

        return ContributionSplit::STATUS_PENDING;
    }

    /**
     * F9 & F10: Effective difficulty weight per member for fairness/workload calculations.
     * Confirmed splits allocate weight by declared percentage; handovers allocate weight
     * by recorded completion percentage; otherwise full weight goes to the assignee.
     *
     * @return array<int, float>
     */
    public function memberWeightAllocation(): array
    {
        if ($this->hasContributionSplit()) {
            if (!$this->isContributionSplitConfirmed()) {
                return [];
            }

            $allocation = [];
            foreach ($this->loadedContributionSplits() as $split) {
                $uid = (int) $split->user_id;
                $allocation[$uid] = round(((float) $this->difficulty_weight) * ((float) $split->declared_percent / 100.0), 2);
            }
            return $allocation;
        }

        if ($this->hasHandovers()) {
            $allocation = [];
            foreach ($this->handoverPercentageAllocation() as $uid => $pct) {
                $credit = round(((float) $this->difficulty_weight) * ($pct / 100.0), 2);
                if ($credit > 0.0) {
                    $allocation[(int) $uid] = $credit;
                }
            }
            return $allocation;
        }

        if ($this->assignee_id) {
            return [(int) $this->assignee_id => (float) $this->difficulty_weight];
        }

        return [];
    }

    /**
     * F7: Check if the task has at least one attached evidence file.
     */
    public function hasEvidence(): bool
    {
        if (isset($this->relations['evidenceFiles'])) {
            return $this->relations['evidenceFiles']->count() > 0;
        }

        return $this->evidenceFiles->count() > 0;
    }

    /**
     * F7: Only peer-verified tasks (Done + verified_by recorded) count toward the fairness score.
     */
    public function isVerified(): bool
    {
        return $this->status === self::STATUS_DONE && !empty($this->verified_by);
    }

    /**
     * F7: Returns the difficulty weight only if the task is peer-verified; otherwise 0.
     */
    public function verifiedWeightForFairness(): int
    {
        return $this->isVerified() ? (int) $this->difficulty_weight : 0;
    }

    /**
     * F7: Append an audit entry to task_verifications.
     */
    public function recordVerification(int $verifierId, string $action, ?string $notes = null): TaskVerification
    {
        return TaskVerification::create([
            'task_id' => $this->id,
            'verifier_id' => $verifierId,
            'action' => $action,
            'notes' => $notes,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Check if a given user can transition this task to target status.
     * Enforces the F6 SRS Acceptance Rules:
     * 1. Only the assignee can start a task (to_do -> in_progress).
     * 2. Only a non-assignee can verify it (in_review -> done).
     * 3. A member cannot move a task to Done directly (must go through in_review).
     *
     * @param string $targetStatus
     * @param int|null $userId
     * @return array{allowed: bool, message: string}
     */
    public function canTransitionTo(string $targetStatus, ?int $userId): array
    {
        if (!in_array($targetStatus, array_keys(self::STATUSES), true)) {
            return ['allowed' => false, 'message' => "Invalid target status: {$targetStatus}."];
        }

        if ($this->status === $targetStatus) {
            return ['allowed' => false, 'message' => "Task is already in status: " . self::STATUSES[$targetStatus] . "."];
        }

        // Completed peer-verified tasks cannot be moved backward
        if ($this->status === self::STATUS_DONE) {
            return [
                'allowed' => false,
                'message' => 'A peer-verified completed task cannot be moved back out of Done.',
            ];
        }

        // Rule: A member cannot move a task to Done directly (must go through In Review)
        if ($targetStatus === self::STATUS_DONE && $this->status !== self::STATUS_IN_REVIEW) {
            return [
                'allowed' => false,
                'message' => 'A task cannot be moved to Done directly. It must first be moved to In Review for peer verification.',
            ];
        }

        // Rule: Cannot jump from To Do directly to In Review (must be started by assignee first)
        if ($this->status === self::STATUS_TO_DO && $targetStatus === self::STATUS_IN_REVIEW) {
            return [
                'allowed' => false,
                'message' => 'A task in To Do must first be started (moved to In Progress) by its assignee before submitting for peer review.',
            ];
        }

        // Rule: Only the assignee can start a task (To Do -> In Progress)
        if ($this->status === self::STATUS_TO_DO && $targetStatus === self::STATUS_IN_PROGRESS) {
            if (!$this->assignee_id) {
                return [
                    'allowed' => false,
                    'message' => 'Task must have an assignee before it can be started.',
                ];
            }
            if ($userId === null || (int)$this->assignee_id !== (int)$userId) {
                return [
                    'allowed' => false,
                    'message' => 'Only the assigned team member can start this task (move to In Progress).',
                ];
            }
        }

        // Rule: Tasks in In Review cannot skip backward to To Do (must return to In Progress with a reason)
        if ($this->status === self::STATUS_IN_REVIEW && $targetStatus === self::STATUS_TO_DO) {
            return [
                'allowed' => false,
                'message' => 'A task in In Review can only be verified (Done) or returned to In Progress with a mandatory reason.',
            ];
        }

        // Rule: Only a non-assignee can verify it (In Review -> Done) and evidence must be attached (F7)
        if ($this->status === self::STATUS_IN_REVIEW && $targetStatus === self::STATUS_DONE) {
            if ($userId === null) {
                return [
                    'allowed' => false,
                    'message' => 'An active reviewer must be selected to verify this task.',
                ];
            }
            if ((int)$this->assignee_id === (int)$userId) {
                return [
                    'allowed' => false,
                    'message' => 'Only a non-assignee teammate can verify this task and move it to Done. Self-verification is strictly prohibited.',
                ];
            }
            if (!$this->hasEvidence()) {
                return [
                    'allowed' => false,
                    'message' => 'A task without attached evidence cannot be verified. Please upload evidence in the Evidence Vault (F11) first.',
                ];
            }
        }

        // Return from In Review to In Progress (rejection / revision)
        if ($this->status === self::STATUS_IN_REVIEW && $targetStatus === self::STATUS_IN_PROGRESS) {
            if ($userId === null || (int)$this->assignee_id === (int)$userId) {
                return [
                    'allowed' => false,
                    'message' => 'Only a reviewer (non-assignee) can return a task from In Review to In Progress.',
                ];
            }
        }

        return ['allowed' => true, 'message' => 'Transition allowed.'];
    }
}
