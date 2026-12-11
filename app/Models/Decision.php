<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something a person settled on a project: a part to keep, an answer to a
 * question, an approved pass. Agents read these; only people make them.
 */
class Decision extends Model
{
    public const KIND_KEEP = 'keep';

    public const KIND_ANSWER = 'answer';

    public const KIND_APPROVAL = 'approval';

    protected $fillable = [
        'project_id',
        'review_id',
        'annotation_id',
        'kind',
        'text',
        'detail',
        'page',
        'pass',
        'decided_by',
        'decided_at',
        'retired_at',
    ];

    protected function casts(): array
    {
        return [
            'pass' => 'integer',
            'decided_at' => 'datetime',
            'retired_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(Review::class);
    }

    public function annotation(): BelongsTo
    {
        return $this->belongsTo(Annotation::class);
    }

    /**
     * The compact shape agents read.
     *
     * @return array<string, mixed>
     */
    public function toAgentArray(): array
    {
        return array_filter([
            'kind' => $this->kind,
            'text' => $this->text,
            'detail' => $this->detail,
            'page' => $this->page,
            'pass' => $this->pass,
            'decided_by' => $this->decided_by,
            'decided_at' => $this->decided_at?->toDateString(),
        ], fn ($value) => $value !== null && $value !== '');
    }
}
