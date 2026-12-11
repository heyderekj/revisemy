<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\User;
use App\Models\Workspace;
use App\Services\AccountService;
use App\Services\TeamService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Inviting people into the workspace this browser has open, taking them out,
 * accepting an invite, and switching between workspaces you're in.
 */
class TeamController extends Controller
{
    public function __construct(
        protected TeamService $team,
        protected AccountService $accounts,
    ) {}

    public function invite(Request $request): RedirectResponse
    {
        [$account, $workspace] = $this->current();

        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:254'],
        ], [
            'email.required' => 'Enter their email address.',
            'email.email' => 'That doesn’t look like an email address.',
        ]);

        try {
            $invite = $this->team->invite($workspace, $account, $data['email']);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['invite' => $e->getMessage()]);
        }

        return back()->with('team_status', "Invite sent to {$invite->email}");
    }

    public function cancel(int $invite): RedirectResponse
    {
        [, $workspace] = $this->current();
        $this->team->cancelInvite($workspace, $invite);

        return back()->with('team_status', 'Invite cancelled.');
    }

    public function remove(Account $member): RedirectResponse
    {
        [$account, $workspace] = $this->current();

        if (! $this->team->isOwner($account, $workspace) || ! $this->team->isMember($member, $workspace)) {
            abort(403);
        }

        if (! $this->team->remove($workspace, $member)) {
            return back()->withErrors(['invite' => 'A workspace keeps at least one owner.']);
        }

        return back()->with('team_status', "Removed {$member->email}");
    }

    public function leave(Request $request): RedirectResponse
    {
        [$account, $workspace] = $this->current();

        if (! $this->team->remove($workspace, $account)) {
            return back()->withErrors(['invite' => 'You’re the only owner, so you can’t leave this workspace.']);
        }

        Auth::guard('web')->logout();
        $request->session()->regenerate();

        return redirect()->route('reviews.index');
    }

    public function open(Request $request, string $workspace): RedirectResponse
    {
        $account = $this->account();
        $target = Workspace::query()->where('public_id', $workspace)->first();
        $user = $target ? $this->accounts->userFor($account, $target) : null;

        abort_unless($user, 404);

        Auth::guard('web')->login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->route('reviews.index');
    }

    public function show(string $token): View
    {
        $invite = $this->team->findInvite($token);

        return view('account.invite', [
            'token' => $token,
            'invite' => $invite,
            'inviter' => $invite?->inviter?->displayName(),
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $accepted = $this->team->accept($token);

        if (! $accepted) {
            return redirect()->route('team.invite', ['token' => $token]);
        }

        $user = $this->accounts->userFor($accepted['account'], $accepted['workspace']);

        Auth::guard('account')->login($accepted['account'], remember: true);
        Auth::guard('web')->login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->route('reviews.index');
    }

    protected function account(): Account
    {
        $account = Auth::guard('account')->user();

        abort_unless($account instanceof Account, 403);

        return $account;
    }

    /**
     * The signed-in person and the workspace this browser has open, which
     * must be one of theirs.
     *
     * @return array{0: Account, 1: Workspace}
     */
    protected function current(): array
    {
        $account = $this->account();
        $user = Auth::guard('web')->user();
        $workspace = $user instanceof User ? Workspace::find($user->workspace_id) : null;

        abort_unless($workspace && $this->team->isMember($account, $workspace), 403);

        return [$account, $workspace];
    }
}
