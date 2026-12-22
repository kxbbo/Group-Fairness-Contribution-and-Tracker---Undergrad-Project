<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** F3: who accepted which version of a charter, and when. */
class CharterAcceptance extends Model
{
    protected $fillable = ['charter_id', 'user_id', 'charter_version', 'accepted_at', 'ip_address'];

    protected function casts(): array
    {
        return ['charter_version' => 'integer', 'accepted_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
