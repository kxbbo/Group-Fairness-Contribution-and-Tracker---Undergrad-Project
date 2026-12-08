<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * F7: Peer-Verified Completion audit record.
 * Logs every verification ('verified') or revision return ('returned') action on a task.
 */
class TaskVerification extends Model
{
    use HasFactory;

    public const ACTION_VERIFIED = 'verified';
    public const ACTION_RETURNED = 'returned';

    public const UPDATED_AT = null;
    public $timestamps = false;

    protected $table = 'task_verifications';

    protected $fillable = [
        'task_id',
        'verifier_id',
        'action',
        'notes',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'task_id' => 'integer',
            'verifier_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'task_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verifier_id');
    }
}
