<?php

namespace App\Services;

use App\Exceptions\TryLimitReachedException;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * The workspace this browser has open, and a new try workspace for one that
 * has none. Made the way Connect makes one, so a later Connect from this
 * browser reuses it instead of making another.
 */
class BrowserWorkspace
{
    public function __construct(
        protected TryTokenService $tryTokens,
        protected TryTokenGate $gate,
        protected Turnstile $turnstile,
    ) {}

    public function user(): ?User
    {
        $user = Auth::guard('web')->user();

        return $user instanceof User && $user->workspace ? $user : null;
    }

    /**
     * @throws RuntimeException with what to tell the person
     */
    public function userOrNew(Request $request): User
    {
        if ($user = $this->user()) {
            return $user;
        }

        if (! $this->turnstile->passes($request)) {
            throw new TryLimitReachedException(Turnstile::MESSAGE);
        }

        $this->gate->assertCanOpenWorkspace($request);

        $user = $this->tryTokens->createWorkspaceUser();
        Auth::guard('web')->login($user, remember: true);
        $request->session()->regenerate();

        return $user;
    }
}
