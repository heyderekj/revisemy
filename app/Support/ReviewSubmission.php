<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * One press of the /new form's submit button, followed outside the request
 * that makes the review. The progress dialog names each press with an id of
 * its own. If the stream to the dialog drops (a proxy closing a quiet
 * connection, a phone switching networks), the work carries on, and the
 * dialog asks here how it went instead of giving up. A second post with the
 * same id while the first is still running follows the first rather than
 * starting, and paying for, another capture.
 */
final class ReviewSubmission
{
    /** How long anyone can ask about a press (seconds). */
    public const TTL = 900;

    /**
     * No step or heartbeat for this long (seconds) means the request making
     * the review has died. A capture sends a heartbeat every
     * ToolProgress::HEARTBEAT_SECONDS while it waits, so this is generous.
     */
    public const STALE_SECONDS = 90;

    public const WORKING = 'working';

    public const DONE = 'done';

    public const FAILED = 'failed';

    public const LOST = 'lost';

    public function __construct(public readonly int $userId, public readonly string $id) {}

    /** The press this request names, if it names one. */
    public static function from(Request $request, User $user): ?self
    {
        $id = $request->input('submission');

        return self::find($user, $id);
    }

    public static function find(User $user, mixed $id): ?self
    {
        return is_string($id) && self::validId($id) ? new self((int) $user->getKey(), $id) : null;
    }

    public static function validId(string $id): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9-]{16,64}$/', $id);
    }

    /**
     * Claim this press for the request making the review. False when another
     * request already has it and is still going, so this one should follow it.
     * A press that finished, failed or went quiet can be tried again.
     */
    public function begin(): bool
    {
        $fresh = $this->fresh();

        if (Cache::add($this->key(), $fresh, self::TTL)) {
            return true;
        }

        if ($this->status()['state'] === self::WORKING) {
            return false;
        }

        Cache::put($this->key(), $fresh, self::TTL);

        return true;
    }

    /** A step the dialog ticks off, kept so a dialog that reconnects can catch up. */
    public function step(?string $step): void
    {
        $state = $this->raw() ?? $this->fresh();

        if ($step !== null && ! in_array($step, $state['steps'], true)) {
            $state['steps'][] = $step;
        }

        $state['beat'] = now()->getTimestamp();
        $this->save($state);
    }

    public function beat(): void
    {
        $this->step(null);
    }

    public function done(string $url): void
    {
        $this->save(['state' => self::DONE, 'done' => $url, 'beat' => now()->getTimestamp()] + ($this->raw() ?? $this->fresh()));
    }

    public function failed(string $error): void
    {
        $this->save(['state' => self::FAILED, 'error' => $error, 'beat' => now()->getTimestamp()] + ($this->raw() ?? $this->fresh()));
    }

    /** The request died before it could say how it went. */
    public function lost(): void
    {
        $state = $this->raw();

        if ($state !== null && $state['state'] === self::WORKING) {
            $this->save(['state' => self::LOST] + $state);
        }
    }

    /**
     * Where this press stands: working, done (with the review's address),
     * failed (with why) or lost. Null when nothing has been heard of it.
     *
     * @return array{state: string, steps: list<string>, done?: string, error?: string}|null
     */
    public function status(): ?array
    {
        $state = $this->raw();

        if ($state === null) {
            return null;
        }

        if ($state['state'] === self::WORKING && now()->getTimestamp() - $state['beat'] > self::STALE_SECONDS) {
            $state['state'] = self::LOST;
        }

        return array_filter([
            'state' => $state['state'],
            'steps' => $state['steps'],
            'done' => $state['done'] ?? null,
            'error' => $state['error'] ?? null,
        ], fn ($value) => $value !== null);
    }

    /**
     * @return array{state: string, steps: list<string>, beat: int, done?: string, error?: string}|null
     */
    private function raw(): ?array
    {
        $state = Cache::get($this->key());

        return is_array($state) && isset($state['state'], $state['beat']) ? $state + ['steps' => []] : null;
    }

    /**
     * @return array{state: string, steps: list<string>, beat: int}
     */
    private function fresh(): array
    {
        return ['state' => self::WORKING, 'steps' => [], 'beat' => now()->getTimestamp()];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function save(array $state): void
    {
        Cache::put($this->key(), $state, self::TTL);
    }

    private function key(): string
    {
        return "review-submission:{$this->userId}:{$this->id}";
    }
}
