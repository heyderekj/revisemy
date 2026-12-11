<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A one-time link mailed to sign in. Only a hash of its token is stored.
 * workspace_id is the workspace the asking browser was already using, which
 * the account takes on when the link is opened, if no one has it yet.
 */
class SignInLink extends Model
{
    public const MINUTES = 15;

    protected $fillable = ['email', 'token_hash', 'workspace_id', 'expires_at', 'used_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime'];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function isUsable(): bool
    {
        return $this->used_at === null && $this->expires_at->isFuture();
    }
}
