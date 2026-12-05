<?php

namespace Modules\Accounts\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Accounts\Domain\Enums\MemberStatus;
use Modules\Accounts\Domain\Factories\UserFactory;
use Modules\Accounts\Domain\Models\User;
use Modules\Accounts\Domain\Support\Registration;
use Modules\Accounts\Http\Livewire\AccountPage;
use Modules\Accounts\Http\Livewire\AdminUsers;
use Modules\Accounts\Http\Livewire\Login;
use Modules\Accounts\Http\Livewire\Register;
use Modules\Accounts\Mail\LoginCodeMail;
use Modules\Accounts\Mail\NoticeMail;
use Tests\TestCase;

/** The sign-in code by e-mail, and accounts that ask to be created and wait for approval. */
class SecurityFlowsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['xiahdeh.turnstile' => ['site_key' => null, 'secret' => null]]);   // the sign-in forms skip the anti-robot check without keys (one test turns it on)
    }

    private function code(): string
    {
        return Mail::sent(LoginCodeMail::class)->last()->code;
    }

    private function loginAs(User $user): Testable
    {
        return Livewire::test(Login::class)->set('email', $user->email)->set('password', 'password')->call('login');
    }

    // ── Sign-in code ────────────────────────────────────────────────────────

    public function test_an_administrator_is_signed_in_only_after_the_code_sent_by_e_mail(): void
    {
        Mail::fake();
        $admin = UserFactory::new()->admin()->create();

        $step = $this->loginAs($admin)->assertNoRedirect()->assertSee('Check your e-mail');
        $this->assertGuest();
        Mail::assertSent(LoginCodeMail::class, fn (LoginCodeMail $mail) => $mail->hasTo($admin->email) && preg_match('/^\d{6}$/', $mail->code) === 1);

        $step->set('code', '000000')->call('verify')->assertHasErrors('code');
        $this->assertGuest();

        $step->set('code', $this->code())->call('verify')->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_a_member_signs_in_directly_unless_he_asked_for_the_code(): void
    {
        Mail::fake();
        $member = UserFactory::new()->create();

        $this->loginAs($member)->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($member);
        Mail::assertNothingSent();

        auth()->logout();
        $asked = UserFactory::new()->create(['two_factor_email' => true]);
        $this->loginAs($asked)->assertNoRedirect();
        $this->assertGuest();
        Mail::assertSent(LoginCodeMail::class);
    }

    public function test_the_password_alone_never_signs_an_administrator_in(): void
    {
        Mail::fake();
        $admin = UserFactory::new()->admin()->create();

        $this->post(route('logout'));
        $this->loginAs($admin);
        $this->get(route('scans.create'))->assertRedirect(route('login'));
    }

    public function test_five_wrong_codes_end_the_step_and_a_stale_code_is_refused(): void
    {
        Mail::fake();
        $admin = UserFactory::new()->admin()->create();
        $step = $this->loginAs($admin);
        $good = $this->code();

        foreach (range(1, 5) as $ignored) {
            $step->set('code', '111111')->call('verify');
        }
        $step->set('code', $good)->call('verify')->assertHasErrors('code');   // the step is over: even the right code is refused now
        $this->assertGuest();

        $step = $this->loginAs($admin);
        $good = $this->code();
        $this->travel(11)->minutes();
        $step->set('code', $good)->call('verify')->assertHasErrors('code');
        $this->assertGuest();
    }

    public function test_a_new_code_can_be_asked_after_a_minute_and_replaces_the_old_one(): void
    {
        Mail::fake();
        $step = $this->loginAs(UserFactory::new()->admin()->create());
        $first = $this->code();

        $step->call('resend')->assertDispatched('toast', type: 'warning');   // too soon
        $this->travel(61)->seconds();
        $step->call('resend')->assertDispatched('toast', type: 'success');
        $second = $this->code();

        $step->set('code', $first)->call('verify')->assertHasErrors('code');
        $step->set('code', $second)->call('verify')->assertRedirect(route('home'));
    }

    public function test_a_member_turns_the_code_on_and_needs_his_password_to_turn_it_off(): void
    {
        $member = UserFactory::new()->create();

        Livewire::actingAs($member)->test(AccountPage::class)
            ->call('setTwoFactor', true)->assertDispatched('toast', type: 'success');
        $this->assertTrue($member->refresh()->two_factor_email);

        Livewire::actingAs($member)->test(AccountPage::class)
            ->call('setTwoFactor', false)->assertHasErrors('twoFactorPassword')
            ->set('twoFactorPassword', 'password')->call('setTwoFactor', false)->assertHasNoErrors();
        $this->assertFalse($member->refresh()->two_factor_email);

        Livewire::actingAs(UserFactory::new()->admin()->create())->test(AccountPage::class)->call('setTwoFactor', false)->assertForbidden();
    }

    // ── Accounts that wait for approval ─────────────────────────────────────

    public function test_registration_is_closed_until_an_administrator_opens_it(): void
    {
        $this->get(route('register'))->assertNotFound();
        $this->get(route('login'))->assertDontSee(route('register'), false);

        Registration::set(true);
        $this->get(route('register'))->assertOk();
        $this->get(route('login'))->assertSee(route('register'), false);
    }

    public function test_a_new_account_waits_for_approval_and_the_administrator_is_told(): void
    {
        Mail::fake();
        Registration::set(true);

        Livewire::test(Register::class)
            ->set('name', 'Marie Dupont')->set('email', 'Marie@Dupont.fr')->set('password', 'Un-bon-mot2passe')->set('passwordConfirmation', 'Un-bon-mot2passe')
            ->call('register')->assertHasNoErrors()->assertSet('sent', true);

        $user = User::query()->where('email', 'marie@dupont.fr')->firstOrFail();
        $this->assertSame(MemberStatus::Pending, $user->status);
        $this->assertFalse($user->isAdministrator());
        Mail::assertSent(NoticeMail::class, fn (NoticeMail $mail) => $mail->hasTo(config('xiahdeh.support_email')) && str_contains(implode(' ', $mail->lines), 'marie@dupont.fr'));

        Livewire::test(Login::class)->set('email', 'marie@dupont.fr')->set('password', 'Un-bon-mot2passe')->call('login')
            ->assertHasErrors('email');
        $this->assertGuest();
    }

    public function test_registration_checks_its_fields_and_turns_robots_away(): void
    {
        Mail::fake();
        Registration::set(true);
        UserFactory::new()->create(['email' => 'taken@example.com']);

        Livewire::test(Register::class)->set('email', 'taken@example.com')->set('password', 'court')->set('passwordConfirmation', 'autre')->call('register')
            ->assertHasErrors(['name', 'email', 'password']);

        Livewire::test(Register::class)->set('website', 'http://spam.example')->set('name', 'Bot')->set('email', 'bot@example.com')->set('password', 'Un-bon-mot2passe')->set('passwordConfirmation', 'Un-bon-mot2passe')->call('register');
        $this->assertDatabaseMissing('users', ['email' => 'bot@example.com']);
        Mail::assertNothingSent();
    }

    public function test_the_administrator_approves_or_refuses_and_the_person_is_told(): void
    {
        Mail::fake();
        $admin = UserFactory::new()->admin()->create();
        $pending = UserFactory::new()->create(['status' => MemberStatus::Pending, 'email' => 'wait@example.com']);
        $other = UserFactory::new()->create(['status' => MemberStatus::Pending]);

        $page = Livewire::actingAs($admin)->test(AdminUsers::class)->assertSee('Waiting for approval');
        $page->call('approve', $pending->id)->assertDispatched('toast', type: 'success');
        $page->call('reject', $other->id);

        $this->assertSame(MemberStatus::Active, $pending->refresh()->status);
        $this->assertSame(MemberStatus::Rejected, $other->refresh()->status);
        Mail::assertSent(NoticeMail::class, fn (NoticeMail $mail) => $mail->hasTo('wait@example.com'));

        $page->call('toggleRegistration');
        $this->assertTrue(Registration::isOpen());
        $page->call('toggleSuspension', $other->id)->assertStatus(422);   // a refused account is not "suspended": it can only be approved
    }

    public function test_only_administrators_manage_registrations_and_approvals(): void
    {
        Livewire::actingAs(UserFactory::new()->create())->test(AdminUsers::class)->assertForbidden();
    }

    public function test_a_new_account_takes_the_lowest_free_number(): void
    {
        $ids = fn () => User::query()->orderBy('id')->pluck('id')->all();
        $users = collect(range(1, 5))->map(fn () => UserFactory::new()->create());
        $this->assertSame([1, 2, 3, 4, 5], $ids());

        $users[1]->delete();   // 2
        $users[3]->delete();   // 4
        $this->assertSame(2, UserFactory::new()->create()->id);
        $this->assertSame(4, UserFactory::new()->create()->id);
        $this->assertSame(6, UserFactory::new()->create()->id);
        $this->assertSame([1, 2, 3, 4, 5, 6], $ids());

        User::query()->delete();
        $this->assertSame(1, UserFactory::new()->create()->id, 'an empty table starts again at 1');
    }
}
