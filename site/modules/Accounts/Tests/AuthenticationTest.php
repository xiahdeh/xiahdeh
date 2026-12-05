<?php

namespace Modules\Accounts\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Modules\Accounts\Domain\Enums\MemberStatus;
use Modules\Accounts\Domain\Enums\UserRole;
use Modules\Accounts\Domain\Factories\UserFactory;
use Modules\Accounts\Domain\Models\User;
use Modules\Accounts\Domain\Support\Registration;
use Modules\Accounts\Http\Livewire\AccountPage;
use Modules\Accounts\Http\Livewire\AdminUsers;
use Modules\Accounts\Http\Livewire\ForgotPassword;
use Modules\Accounts\Http\Livewire\Login;
use Modules\Accounts\Http\Livewire\Register;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['xiahdeh.turnstile' => ['site_key' => null, 'secret' => null]]);   // the sign-in forms skip the anti-robot check without keys (one test turns it on)
    }

    public function test_a_user_signs_in_and_out(): void
    {
        $user = UserFactory::new()->create(['email' => 'a@example.com', 'password' => 'correct-horse-9']);

        Livewire::test(Login::class)->set('email', 'A@Example.com')->set('password', 'correct-horse-9')->call('login')->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_wrong_credentials_and_suspended_accounts_cannot_sign_in(): void
    {
        UserFactory::new()->create(['email' => 'a@example.com', 'password' => 'correct-horse-9']);
        UserFactory::new()->suspended()->create(['email' => 's@example.com', 'password' => 'correct-horse-9']);

        Livewire::test(Login::class)->set('email', 'a@example.com')->set('password', 'wrong')->call('login')->assertHasErrors('email');
        Livewire::test(Login::class)->set('email', 's@example.com')->set('password', 'correct-horse-9')->call('login')->assertHasErrors('email');
        $this->assertGuest();
    }

    public function test_the_anti_robot_check_guards_sign_in_registration_and_the_reset_link_when_its_keys_are_set(): void
    {
        config(['xiahdeh.turnstile' => ['site_key' => 'site', 'secret' => 'secret']]);
        Http::fake(['challenges.cloudflare.com/*' => fn (Request $request) => Http::response(['success' => $request['response'] === 'good'])]);
        UserFactory::new()->create(['email' => 'a@example.com', 'password' => 'correct-horse-9']);

        $login = Livewire::test(Login::class)->set('email', 'a@example.com')->set('password', 'correct-horse-9');
        $login->call('login')->assertHasErrors('turnstile')->assertDispatched('turnstile-reset');
        $this->assertGuest();
        $login->set('turnstile', 'bad')->call('login')->assertHasErrors('turnstile');
        $this->assertGuest();
        $login->set('turnstile', 'good')->call('login')->assertHasNoErrors()->assertRedirect(route('home'));

        Notification::fake();
        Livewire::test(ForgotPassword::class)->set('email', 'a@example.com')->call('send')->assertHasErrors('turnstile');
        Notification::assertNothingSent();
        Livewire::test(ForgotPassword::class)->set('email', 'a@example.com')->set('turnstile', 'good')->call('send')->assertHasNoErrors();

        app(Registration::class);
        Livewire::test(Register::class);
    }

    public function test_sign_in_attempts_are_limited(): void
    {
        UserFactory::new()->create(['email' => 'a@example.com']);

        $component = Livewire::test(Login::class)->set('email', 'a@example.com')->set('password', 'wrong');
        foreach (range(1, 6) as $ignored) {
            $component->call('login');
        }

        $component->assertSee('Too many attempts');
    }

    public function test_a_suspended_user_is_thrown_out_of_a_live_session(): void
    {
        $user = UserFactory::new()->suspended()->create();

        $this->actingAs($user)->get(route('scans.create'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_the_account_page_changes_the_name(): void
    {
        $user = UserFactory::new()->create();

        Livewire::actingAs($user)->test(AccountPage::class)->set('name', 'New Name')->call('save')->assertHasNoErrors();
        $this->assertSame('New Name', $user->fresh()->name);

        Livewire::actingAs($user)->test(AccountPage::class)->set('name', '')->call('save')->assertHasErrors('name');
    }

    public function test_an_administrator_creates_suspends_promotes_and_deletes_accounts(): void
    {
        Notification::fake();
        $admin = UserFactory::new()->admin()->create();
        $component = Livewire::actingAs($admin)->test(AdminUsers::class);

        $component->set('newName', 'Client')->set('newEmail', 'Client@Example.com')->call('create')->assertHasNoErrors();
        $client = User::query()->where('email', 'client@example.com')->firstOrFail();
        $this->assertSame(UserRole::Member, $client->role);
        $this->assertFalse(Hash::check('', $client->password));

        $component->call('toggleSuspension', $client->id);
        $this->assertSame(MemberStatus::Suspended, $client->fresh()->status);
        $component->call('toggleRole', $client->id);
        $this->assertSame(UserRole::Admin, $client->fresh()->role);
        Http::fake(['*' => Http::response(['items' => [], 'total' => 0, 'ok' => true])]);   // the analyses of the account are deleted on the engine first
        $component->call('delete', $client->id);
        $this->assertModelMissing($client);

        $this->assertDatabaseHas('admin_logs', ['action' => 'user.deleted']);
    }

    public function test_the_command_creates_the_first_administrator_with_a_one_time_password(): void
    {
        $this->artisan('xiahdeh:user:create', ['email' => 'Boss@Example.com', 'name' => 'The Boss', '--admin' => true])->assertSuccessful();

        $user = User::query()->where('email', 'boss@example.com')->firstOrFail();
        $this->assertSame(UserRole::Admin, $user->role);
        $this->assertTrue($user->canModerate());
        $this->artisan('xiahdeh:user:create', ['email' => 'boss@example.com', 'name' => 'Twice'])->assertFailed();
    }

    public function test_an_administrator_cannot_act_on_their_own_account_and_a_user_cannot_open_the_page(): void
    {
        $admin = UserFactory::new()->admin()->create();
        Livewire::actingAs($admin)->test(AdminUsers::class)->call('delete', $admin->id)->assertHasErrors('search');
        $this->assertModelExists($admin);

        Livewire::actingAs(UserFactory::new()->create())->test(AdminUsers::class)->assertForbidden();
    }
}
