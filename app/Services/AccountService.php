<?php

namespace App\Services;

use App\Mail\SignInLinkMail;
use App\Models\Account;
use App\Models\SignInLink;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Email sign-in, with no password. A link is mailed, opened once, and signs
 * the browser in. The first time, the workspace the browser was already
 * using becomes the account's, so nothing made before signing in is lost.
 */
class AccountService
{
    public function normalizeEmail(string $email): string
    {
        return Str::lower(trim($email));
    }

    /**
     * Mail a sign-in link. $browserWorkspace is the workspace this browser
     * opens now; it is claimed when the link is opened, if still unclaimed.
     */
    public function sendLink(string $email, ?Workspace $browserWorkspace = null): void
    {
        $email = $this->normalizeEmail($email);
        $token = Str::random(48);

        SignInLink::query()->create([
            'email' => $email,
            'token_hash' => hash('sha256', $token),
            'workspace_id' => $browserWorkspace?->isUnclaimed() ? $browserWorkspace->id : null,
            'expires_at' => now()->addMinutes(SignInLink::MINUTES),
        ]);

        Mail::to($email)->send(new SignInLinkMail(route('account.open', ['token' => $token])));
    }

    public function findLink(string $token): ?SignInLink
    {
        $link = SignInLink::query()->where('token_hash', hash('sha256', $token))->first();

        return $link?->isUsable() ? $link : null;
    }

    /**
     * Use a link: the account (made on first sign-in), and the workspace to
     * open, which is the claimed one, else one the account already has, else
     * a new one.
     *
     * @return array{account: Account, workspace: Workspace}|null
     */
    public function useLink(string $token): ?array
    {
        return DB::transaction(function () use ($token): ?array {
            $link = SignInLink::query()
                ->where('token_hash', hash('sha256', $token))
                ->lockForUpdate()
                ->first();

            if (! $link?->isUsable()) {
                return null;
            }

            $link->update(['used_at' => now()]);

            $account = Account::query()->firstOrCreate(['email' => $link->email]);
            $account->email_verified_at ??= now();
            $account->save();

            $workspace = null;

            if ($link->workspace && $link->workspace->isUnclaimed()) {
                $workspace = $this->join($account, $link->workspace, WorkspaceMember::ROLE_OWNER);
            }

            $workspace ??= $this->lastWorkspace($account)
                ?? $this->join($account, app(TryTokenService::class)->createWorkspaceUser()->workspace, WorkspaceMember::ROLE_OWNER);

            return ['account' => $account, 'workspace' => $workspace];
        });
    }

    public function join(Account $account, Workspace $workspace, string $role = WorkspaceMember::ROLE_MEMBER): Workspace
    {
        $account->workspaces()->syncWithoutDetaching([$workspace->id => ['role' => $role]]);

        return $workspace;
    }

    /** The workspace the account most recently worked in. */
    public function lastWorkspace(Account $account): ?Workspace
    {
        $recent = $account->users()->latest('updated_at')->first()?->workspace;

        if ($recent && $account->workspaces()->whereKey($recent->id)->exists()) {
            return $recent;
        }

        return $account->workspaces()->oldest('workspace_members.created_at')->first();
    }

    /**
     * The stand-in user this account works as in the workspace. The web
     * guard signs in as it, so every page that knows a workspace still does.
     */
    public function userFor(Account $account, Workspace $workspace): ?User
    {
        if (! $account->workspaces()->whereKey($workspace->id)->exists()) {
            return null;
        }

        $user = User::query()
            ->where('workspace_id', $workspace->id)
            ->where('account_id', $account->id)
            ->first();

        if ($user) {
            $user->touch();

            return $user;
        }

        return User::query()->create([
            'workspace_id' => $workspace->id,
            'account_id' => $account->id,
            'name' => $account->displayName(),
            'email' => 'member-'.Str::lower((string) Str::ulid()).'@revisemy.local',
            'password' => Str::password(32),
        ]);
    }
}
