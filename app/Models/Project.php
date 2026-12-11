<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * The thing a workspace keeps reviewing, usually one site. Reviews of it
 * share a decision record, so each pass starts from what was settled.
 */
class Project extends Model
{
    protected $fillable = ['workspace_id', 'public_id', 'name', 'key', 'archived_at'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (Project $project): void {
            $project->public_id ??= (string) Str::ulid();
        });
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function decisions(): HasMany
    {
        return $this->hasMany(Decision::class);
    }

    /** Decisions still in force, newest first. */
    public function activeDecisions(): HasMany
    {
        return $this->decisions()->whereNull('retired_at')->latest('decided_at')->latest('id');
    }
}
