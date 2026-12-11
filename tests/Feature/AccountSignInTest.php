<?php

namespace Tests\Feature;

use App\Mail\SignInLinkMail;
use App\Models\Account;
use App\Models\SignInLink;
use App\Models\User;
use App\Models\WorkspaceMember;
use App\Services\AccountService;
use App\Services\TryTokenService;
use App\Support\PassportKeys;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\SignsInAssistants;
use Tests\TestCase;

class AccountSignInTest extends TestCase
{
    use RefreshDatabase, SignsInAssistants;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_asking_for_a_link_mails_one_and_says_the_same_for_anyone(): void
    {
        $this->post('/login', ['email' => 'Dana@Studio.com '])
            ->assertRedirect('/login')
            ->assertSessionHas('sign_in_sent', 'dana@studio.com');

        Mail::assertSent(SignInLinkMail::class, fn (SignInLinkMail $mail) => $mail->hasTo('dana@studio.com')
            && preg_match('#/login/[A-Za-z0-9]{48}$#', $mail->url) === 1);

        $this->assertSame(0, Account::query()->count());
        $this->assertNotSame('', SignInLink::query()->sole()->token_hash);
    }

    public function test_the_old_sign_in_address_sends_people_to_login(): void
    {
        $this->get('/sign-in')->assertRedirect('/login')->assertStatus(301);

        $token = $this->linkFor('dana@studio.com');
        $this->get('/sign-in/'.$token)->assertRedirect('/login/'.$token)->assertStatus(301);
    }

    public function test_opening_a_link_asks_first_and_signing_in_makes_an_account_and_a_workspace(): void
    {
        $token = $this->linkFor('dana@studio.com');

        // A mail scanner following the link spends nothing.
        $this->get('/login/'.$token)->assertOk()->assertSeeText('Log in as dana@studio.com');
        $this->assertNull(SignInLink::query()->sole()->used_at);

        $this->post('/login/'.$token)->assertRedirect('/reviews');

        $account = Account::query()->where('email', 'dana@studio.com')->sole();
        $this->assertNotNull($account->email_verified_at);
        $this->assertAuthenticatedAs($account, 'account');

        $user = auth('web')->user();
        $this->assertInstanceOf(User::class, $user);
        $this->assertSame($account->id, $user->account_id);
        $this->assertSame(WorkspaceMember::ROLE_OWNER, $account->workspaces()->sole()->pivot->role);
    }

    public function test_the_workspace_this_browser_already_used_comes_along(): void
    {
        $try = app(TryTokenService::class)->create()['user'];
        $this->actingAs($try, 'web');

        $this->post('/login', ['email' => 'dana@studio.com']);
        $token = $this->tokenFromMail();
        $this->post('/login/'.$token)->assertRedirect('/reviews');

        $account = Account::query()->sole();
        $this->assertSame($try->workspace_id, $account->workspaces()->sole()->id);
        $this->assertSame($try->workspace_id, auth('web')->user()->workspace_id);
        $this->assertSame($account->id, auth('web')->user()->account_id);
    }

    public function test_a_workspace_someone_already_has_is_never_claimed_again(): void
    {
        $try = app(TryTokenService::class)->create()['user'];
        $owner = Account::query()->create(['email' => 'owner@studio.com']);
        app(AccountService::class)->join($owner, $try->workspace, WorkspaceMember::ROLE_OWNER);

        $this->actingAs($try, 'web');
        $this->post('/login', ['email' => 'someone@else.com']);
        $this->post('/login/'.$this->tokenFromMail());

        $someone = Account::query()->where('email', 'someone@else.com')->sole();
        $this->assertNotSame($try->workspace_id, $someone->workspaces()->sole()->id);
        $this->assertSame(1, $try->workspace->members()->count());
    }

    public function test_a_link_works_once_and_not_after_it_expires(): void
    {
        $token = $this->linkFor('dana@studio.com');
        $this->post('/login/'.$token)->assertRedirect('/reviews');

        $this->post('/sign-out')->assertRedirect('/login');
        $this->post('/login/'.$token)->assertRedirect('/login')->assertSessionHasErrors('email');

        $late = $this->linkFor('dana@studio.com');
        $this->travel(SignInLink::MINUTES + 1)->minutes();
        $this->get('/login/'.$late)->assertOk()->assertSee('This link has expired');
        $this->post('/login/'.$late)->assertSessionHasErrors('email');
    }

    public function test_signing_in_on_another_browser_opens_the_same_workspace(): void
    {
        $this->post('/login/'.$this->linkFor('dana@studio.com'));
        $first = auth('web')->user()->workspace_id;

        $this->post('/sign-out');
        $this->flushSession();

        $this->post('/login/'.$this->linkFor('dana@studio.com'));

        $this->assertSame($first, auth('web')->user()->workspace_id);
        $this->assertSame(1, Account::query()->sole()->workspaces()->count());
    }

    public function test_reviews_page_offers_sign_in_and_shows_who_is_signed_in(): void
    {
        $this->get('/reviews')->assertOk()->assertSee('log in with your email');

        $this->post('/login/'.$this->linkFor('dana@studio.com'));

        $this->get('/reviews')->assertOk()->assertSee('Logged in as dana@studio.com');
    }

    public function test_connecting_an_assistant_while_signed_in_uses_your_workspace(): void
    {
        if (! is_file(storage_path('oauth-private.key'))) {
            $this->artisan('passport:keys', ['--force' => true]);
        }
        PassportKeys::flush();

        $this->post('/login/'.$this->linkFor('dana@studio.com'));
        $account = Account::query()->sole();
        $workspace = $account->workspaces()->sole();
        auth('web')->logout();

        [$response] = $this->authorize($this->register());
        $response->assertRedirect('/connect');
        $this->get('/connect')->assertSee('logged in as dana@studio.com');
        $this->post('/connect')->assertRedirectContains('/oauth/authorize');

        $this->assertSame($workspace->id, auth('web')->user()->workspace_id);
        $this->assertSame($account->id, auth('web')->user()->account_id);
    }

    protected function linkFor(string $email): string
    {
        Mail::fake();
        app(AccountService::class)->sendLink($email);

        return $this->tokenFromMail();
    }

    protected function tokenFromMail(): string
    {
        $url = null;
        Mail::assertSent(SignInLinkMail::class, function (SignInLinkMail $mail) use (&$url) {
            $url = $mail->url;

            return true;
        });

        return basename((string) $url);
    }
}
