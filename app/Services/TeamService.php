<?php

namespace App\Services;

use App\Mail\WorkspaceInviteMail;
use App\Models\Account;
use App\Models\Workspace;
use App\Models\WorkspaceInvite;
use App\Models\WorkspaceMember;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * A team is a workspace with more than one person in it. Everyone in it sees
 * the same reviews, projects and decisions, and spends the same credits.
 * There is no price per person.
 */
class TeamService
{
    /** Enough for any studio; a guard against a runaway list. */
    public const MAX_PEOPLE = 50;

    public function __construct(protected AccountService $accounts) {}

    /** Teams come with Plus. Where pricing is off (self-hosted), always. */
    public function canInvite(Workspace $workspace): bool
    {
        return ! config('billing.pricing_enabled') || $workspace->isPlusActive() || $workspace->isComped();
    }

    public function isMember(Account $account, Workspace $workspace): bool
    {
        return $account->workspaces()->whereKey($workspace->id)->exists();
    }

    public function isOwner(Account $account, Workspace $workspace): bool
    {
        return $account->workspaces()
            ->whereKey($workspace->id)
            ->wherePivot('role', WorkspaceMember::ROLE_OWNER)
            ->exists();
    }

    public function invite(Workspace $workspace, Account $from, string $email): WorkspaceInvite
    {
        $email = $this->accounts->normalizeEmail($email);

        if (! $this->isMember($from, $workspace)) {
            throw new InvalidArgumentException('Only people in this workspace can invite.');
        }

        if (! $this->canInvite($workspace)) {
            throw new InvalidArgumentException('Inviting people comes with Plus.');
        }

        if ($workspace->members()->where('email', $email)->exists()) {
            throw new InvalidArgumentException("{$email} is already in this workspace.");
        }

        $open = $workspace->hasMany(WorkspaceInvite::class)->whereNull('accepted_at')->where('expires_at', '>', now());

        if ($workspace->members()->count() + (clone $open)->count() >= self::MAX_PEOPLE) {
            throw new InvalidArgumentException('A workspace holds up to '.self::MAX_PEOPLE.' people.');
        }

        // Inviting again replaces the earlier link.
        (clone $open)->where('email', $email)->delete();

        $token = Str::random(48);

        $invite = WorkspaceInvite::query()->create([
            'workspace_id' => $workspace->id,
            'invited_by' => $from->id,
            'email' => $email,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(WorkspaceInvite::DAYS),
        ]);

        Mail::to($email)->send(new WorkspaceInviteMail(
            url: route('team.invite', ['token' => $token]),
            inviter: $from->displayName(),
        ));

        return $invite;
    }

    public function findInvite(string $token): ?WorkspaceInvite
    {
        $invite = WorkspaceInvite::query()->where('token_hash', hash('sha256', $token))->first();

        return $invite?->isOpen() ? $invite : null;
    }

    /**
     * Accept an invite: the account for its email (made if new), now a
     * member of the workspace.
     *
     * @return array{account: Account, workspace: Workspace}|null
     */
    public function accept(string $token): ?array
    {
        return DB::transaction(function () use ($token): ?array {
            $invite = WorkspaceInvite::query()
                ->where('token_hash', hash('sha256', $token))
                ->lockForUpdate()
                ->first();

            if (! $invite?->isOpen() || ! $invite->workspace) {
                return null;
            }

            $invite->update(['accepted_at' => now()]);

            $account = Account::query()->firstOrCreate(['email' => $invite->email]);
            $account->email_verified_at ??= now();
            $account->save();

            $this->accounts->join($account, $invite->workspace, WorkspaceMember::ROLE_MEMBER);

            return ['account' => $account, 'workspace' => $invite->workspace];
        });
    }

    public function cancelInvite(Workspace $workspace, int $inviteId): void
    {
        WorkspaceInvite::query()
            ->where('workspace_id', $workspace->id)
            ->whereKey($inviteId)
            ->whereNull('accepted_at')
            ->delete();
    }

    /**
     * Take someone out of the workspace. The last owner stays, so a
     * workspace is never left with no one who can run it.
     */
    public function remove(Workspace $workspace, Account $account): bool
    {
        $owners = $workspace->members()->wherePivot('role', WorkspaceMember::ROLE_OWNER);

        if ($this->isOwner($account, $workspace) && $owners->count() <= 1) {
            return false;
        }

        $workspace->members()->detach($account->id);

        // Their stand-in user stays, so what they did keeps its history, but
        // it no longer opens the workspace for them.
        $workspace->users()->where('account_id', $account->id)->update(['account_id' => null]);

        return true;
    }

    /**
     * People and open invites, for the team section of Your reviews.
     *
     * @return array{people: list<array<string, mixed>>, invites: list<array<string, mixed>>}
     */
    public function roster(Workspace $workspace): array
    {
        return [
            'people' => $workspace->members()
                ->orderBy('workspace_members.created_at')
                ->get()
                ->map(fn (Account $account) => [
                    'id' => $account->id,
                    'email' => $account->email,
                    'name' => $account->displayName(),
                    'owner' => $account->pivot->role === WorkspaceMember::ROLE_OWNER,
                ])
                ->all(),
            'invites' => WorkspaceInvite::query()
                ->where('workspace_id', $workspace->id)
                ->whereNull('accepted_at')
                ->where('expires_at', '>', now())
                ->latest()
                ->get()
                ->map(fn (WorkspaceInvite $invite) => ['id' => $invite->id, 'email' => $invite->email])
                ->all(),
        ];
    }
}
