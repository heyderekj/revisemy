<?php

namespace Tests\Feature;

use App\Mail\WorkspaceInviteMail;
use App\Models\Account;
use App\Models\Review;
use App\Models\Workspace;
use App\Models\WorkspaceInvite;
use App\Models\WorkspaceMember;
use App\Services\AccountService;
use App\Services\TeamService;
use App\Services\TryTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TeamTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['billing.pricing_enabled' => false]);
    }

    public function test_an_owner_invites_someone_who_joins_and_shares_the_reviews(): void
    {
        [$owner, $workspace] = $this->signedInOwner();
        $review = Review::query()->create(['workspace_id' => $workspace->id, 'title' => 'Hero']);

        $this->post('/team/invites', ['email' => 'Sam@Studio.com'])->assertSessionHas('team_status');

        $token = $this->inviteToken();
        $this->post('/sign-out');
        $this->flushSession();

        $this->get('/invite/'.$token)->assertOk()->assertSee('dana@studio.com invited you');
        $this->post('/invite/'.$token)->assertRedirect('/reviews');

        $sam = Account::query()->where('email', 'sam@studio.com')->sole();
        $this->assertAuthenticatedAs($sam, 'account');
        $this->assertSame($workspace->id, auth('web')->user()->workspace_id);
        $this->assertSame(WorkspaceMember::ROLE_MEMBER, $sam->workspaces()->sole()->pivot->role);
        $this->assertSame($workspace->id, $review->fresh()->workspace_id);

        $this->get('/reviews')->assertSee('dana@studio.com')->assertSee('sam@studio.com');
    }

    public function test_an_invite_works_once(): void
    {
        $this->signedInOwner();
        $this->post('/team/invites', ['email' => 'sam@studio.com']);
        $token = $this->inviteToken();

        $this->post('/invite/'.$token)->assertRedirect('/reviews');
        $this->post('/invite/'.$token)->assertRedirect('/invite/'.$token);
        $this->get('/invite/'.$token)->assertSee('This invite has expired');
    }

    public function test_inviting_needs_plus_when_pricing_is_on(): void
    {
        config(['billing.pricing_enabled' => true]);
        [, $workspace] = $this->signedInOwner();

        $this->get('/reviews')->assertSee('Inviting people comes with Plus');
        $this->post('/team/invites', ['email' => 'sam@studio.com'])->assertSessionHasErrors('invite');
        Mail::assertNothingSent();

        $workspace->forceFill(['plan' => Workspace::PLAN_PRO, 'comped_at' => now()])->save();
        // The earlier refusal's errors are still flashed for this request, so check what it did.
        $this->post('/team/invites', ['email' => 'sam@studio.com'])->assertSessionHas('team_status');
        Mail::assertSent(WorkspaceInviteMail::class);
    }

    public function test_someone_already_in_the_workspace_is_not_invited_again(): void
    {
        $this->signedInOwner();

        $this->post('/team/invites', ['email' => 'dana@studio.com'])->assertSessionHasErrors('invite');
    }

    public function test_only_people_in_the_workspace_can_invite(): void
    {
        $this->post('/team/invites', ['email' => 'sam@studio.com'])->assertForbidden();

        $stranger = Account::query()->create(['email' => 'x@y.com']);
        $try = app(TryTokenService::class)->create()['user'];
        $this->actingAs($stranger, 'account')->actingAs($try, 'web');

        $this->post('/team/invites', ['email' => 'sam@studio.com'])->assertForbidden();
    }

    public function test_the_owner_removes_someone_and_the_last_owner_stays(): void
    {
        [$owner, $workspace] = $this->signedInOwner();
        $sam = Account::query()->create(['email' => 'sam@studio.com']);
        app(AccountService::class)->join($sam, $workspace);
        app(AccountService::class)->userFor($sam, $workspace);

        $this->post('/team/members/'.$sam->id.'/remove')->assertSessionHas('team_status');
        $this->assertSame(0, $sam->workspaces()->count());
        $this->assertNull(app(AccountService::class)->userFor($sam, $workspace));

        $this->post('/team/leave')->assertSessionHasErrors('invite');
        $this->assertTrue(app(TeamService::class)->isOwner($owner, $workspace));
    }

    public function test_a_member_cannot_remove_anyone_but_can_leave(): void
    {
        [$owner, $workspace] = $this->signedInOwner();
        $sam = Account::query()->create(['email' => 'sam@studio.com']);
        app(AccountService::class)->join($sam, $workspace);
        $this->actingAs($sam, 'account')->actingAs(app(AccountService::class)->userFor($sam, $workspace), 'web');

        $this->post('/team/members/'.$owner->id.'/remove')->assertForbidden();
        $this->post('/team/leave')->assertRedirect('/reviews');
        $this->assertSame(0, $sam->workspaces()->count());
    }

    public function test_someone_in_two_workspaces_switches_between_them(): void
    {
        [$owner, $first] = $this->signedInOwner();
        $second = app(TryTokenService::class)->createWorkspaceUser()->workspace;
        app(AccountService::class)->join($owner, $second);
        $stranger = app(TryTokenService::class)->createWorkspaceUser()->workspace;

        $this->post('/workspaces/'.$second->public_id.'/open')->assertRedirect('/reviews');
        $this->assertSame($second->id, auth('web')->user()->workspace_id);

        $this->post('/workspaces/'.$stranger->public_id.'/open')->assertNotFound();
        $this->assertSame($second->id, auth('web')->user()->workspace_id);
    }

    /**
     * @return array{0: Account, 1: Workspace}
     */
    protected function signedInOwner(): array
    {
        $account = Account::query()->create(['email' => 'dana@studio.com', 'email_verified_at' => now()]);
        $workspace = app(TryTokenService::class)->createWorkspaceUser()->workspace;
        $accounts = app(AccountService::class);
        $accounts->join($account, $workspace, WorkspaceMember::ROLE_OWNER);

        $this->actingAs($account, 'account')->actingAs($accounts->userFor($account, $workspace), 'web');

        return [$account, $workspace];
    }

    protected function inviteToken(): string
    {
        $url = null;
        Mail::assertSent(WorkspaceInviteMail::class, function (WorkspaceInviteMail $mail) use (&$url) {
            $url = $mail->url;

            return true;
        });

        $this->assertNotNull(WorkspaceInvite::query()->latest('id')->first());

        return basename((string) $url);
    }
}
