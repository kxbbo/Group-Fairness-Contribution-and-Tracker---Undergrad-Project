<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * F10: Handover Credit Log
 * Immutable log recording partial completion percentage and handover note
 * when a task is reassigned from one member to another.
 */
class TaskHandover extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;
    public $timestamps = false;

    protected $table = 'task_handovers';

    protected $fillable = [
        'task_id',
        'from_user_id',
        'to_user_id',
        'percent_done',
        'handover_note',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'task_id' => 'integer',
            'from_user_id' => 'integer',
            'to_user_id' => 'integer',
            'percent_done' => 'float',
            'created_at' => 'datetime',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'task_id');
    }

    public function fromUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    public function toUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    /**
     * F10 Acceptance Rule: Handover history cannot be edited once recorded.
     */
    public function update(array $attributes = [], array $options = []): bool
    {
        throw new \LogicException('Handover credit log records are immutable and cannot be edited.');
    }

    /**
     * F10 Acceptance Rule: Allow initial insert, block updates to persisted handover records.
     */
    public function save(array $options = []): bool
    {
        if ($this->exists) {
            throw new \LogicException('Handover credit log records are immutable and cannot be edited.');
        }

        return parent::save(...func_get_args());
    }

    /**
     * F10 Acceptance Rule: Handover history cannot be deleted once recorded.
     */
    public function delete(): bool
    {
        throw new \LogicException('Handover credit log records are immutable and cannot be deleted.');
    }
}
