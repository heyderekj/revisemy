<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * A person who signed in with their email. Optional: try tokens and Connect
 * work without one. An account belongs to workspaces through memberships,
 * and works in each as a stand-in user, so every page and tool that knows
 * a workspace keeps working unchanged.
 */
class Account extends Authenticatable
{
    protected $fillable = ['email', 'name', 'email_verified_at'];

    protected $hidden = ['remember_token'];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime'];
    }

    public function workspaces(): BelongsToMany
    {
        return $this->belongsToMany(Workspace::class, 'workspace_members')
            ->using(WorkspaceMember::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function displayName(): string
    {
        return $this->name ?: $this->email;
    }
}
