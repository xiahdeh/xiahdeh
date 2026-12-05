<?php

namespace Modules\Accounts\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Modules\Accounts\Domain\Factories\UserFactory;
use Modules\Accounts\Domain\Models\EmailChange;
use Modules\Accounts\Domain\Models\User;
use Modules\Accounts\Http\Livewire\AccountPage;
use Modules\Accounts\Mail\NoticeMail;
use Tests\TestCase;

/** What a member does about their own account: change the e-mail (confirmed from the new address), download their data, delete the account. */
class AccountSelfServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['xiahdeh.turnstile' => ['site_key' => null, 'secret' => null]]);   // the sign-in forms skip the anti-robot check without keys (one test turns it on)
    }

    private function link(string $mailTo): string
    {
        $url = null;
        Mail::assertSent(NoticeMail::class, function (NoticeMail $mail) use ($mailTo, &$url) {
            if (! $mail->hasTo($mailTo) || $mail->buttonUrl === null) {
                return false;
            }
            $url = $mail->buttonUrl;

            return true;
        });

        return $url;
    }

    public function test_the_e_mail_changes_only_after_the_link_sent_to_the_new_address(): void
    {
        Mail::fake();
        $user = UserFactory::new()->create(['email' => 'old@example.com', 'password' => 'correct-horse-9']);
        UserFactory::new()->create(['email' => 'taken@example.com']);
        $page = Livewire::actingAs($user)->test(AccountPage::class);

        $page->set('newEmail', 'new@example.com')->call('requestEmailChange')->assertHasErrors('emailPassword');
        $page->set('emailPassword', 'correct-horse-9')->set('newEmail', 'taken@example.com')->call('requestEmailChange')->assertHasErrors('newEmail');
        $page->set('newEmail', 'old@example.com')->call('requestEmailChange')->assertHasErrors('newEmail');
        $this->assertSame(0, EmailChange::query()->count());

        $page->set('emailPassword', 'correct-horse-9')->set('newEmail', 'New@Example.com')->call('requestEmailChange')->assertHasNoErrors();
        $this->assertSame('old@example.com', $user->fresh()->email);   // nothing changes yet
        Mail::assertSent(NoticeMail::class, fn (NoticeMail $mail) => $mail->hasTo('old@example.com'));   // the old address is warned

        $this->actingAs($user)->get($this->link('new@example.com'))->assertRedirect(route('account.settings'));
        $this->assertSame('new@example.com', $user->fresh()->email);
        $this->assertSame(0, EmailChange::query()->count());
    }

    public function test_a_bad_expired_or_foreign_confirmation_link_changes_nothing(): void
    {
        Mail::fake();
        $user = UserFactory::new()->create(['email' => 'old@example.com', 'password' => 'correct-horse-9']);
        Livewire::actingAs($user)->test(AccountPage::class)->set('newEmail', 'new@example.com')->set('emailPassword', 'correct-horse-9')->call('requestEmailChange');
        $link = $this->link('new@example.com');

        $this->actingAs($user)->get(route('account.email.confirm', ['token' => str_repeat('a', 40)]))->assertRedirect(route('account.settings'));
        EmailChange::query()->update(['expires_at' => now()->subMinute()]);
        $this->get($link)->assertRedirect(route('account.settings'));
        $this->assertSame('old@example.com', $user->fresh()->email);

        EmailChange::query()->update(['expires_at' => now()->addHour()]);
        $this->flushSession();
        $this->actingAs(UserFactory::new()->create())->get($link)->assertRedirect(route('account.settings'));   // somebody else, signed in
        $this->assertSame('old@example.com', $user->fresh()->email);
    }

    public function test_a_pending_change_can_be_canceled(): void
    {
        Mail::fake();
        $user = UserFactory::new()->create(['password' => 'correct-horse-9']);
        $page = Livewire::actingAs($user)->test(AccountPage::class)->set('newEmail', 'new@example.com')->set('emailPassword', 'correct-horse-9')->call('requestEmailChange');
        $this->assertSame(1, EmailChange::query()->count());

        $page->call('cancelEmailChange');
        $this->assertSame(0, EmailChange::query()->count());
    }

    public function test_a_member_downloads_their_data_with_the_password(): void
    {
        $user = UserFactory::new()->create(['password' => 'correct-horse-9']);
        Http::fake(['*' => Http::response(['items' => [], 'total' => 0])]);
        $page = Livewire::actingAs($user)->test(AccountPage::class);

        $page->call('export')->assertHasErrors('exportPassword')->assertNoFileDownloaded();
        $page->set('exportPassword', 'correct-horse-9')->call('export')->assertHasNoErrors()->assertFileDownloaded();
    }

    public function test_a_member_deletes_their_account_with_the_password_and_the_box_ticked(): void
    {
        Mail::fake();
        Http::fake(['*' => Http::response(['items' => [], 'total' => 0, 'ok' => true])]);
        UserFactory::new()->admin()->create();
        $user = UserFactory::new()->create(['email' => 'bye@example.com', 'password' => 'correct-horse-9']);
        $page = Livewire::actingAs($user)->test(AccountPage::class);

        $page->set('deletePassword', 'correct-horse-9')->call('delete')->assertHasErrors('confirmDelete');
        $page->set('confirmDelete', true)->set('deletePassword', 'wrong')->call('delete')->assertHasErrors('deletePassword');
        $this->assertNotNull(User::query()->find($user->id));

        $page->set('deletePassword', 'correct-horse-9')->call('delete')->assertRedirect(route('login'));
        $this->assertNull(User::query()->find($user->id));
        $this->assertDatabaseHas('admin_logs', ['action' => 'user.deleted_self']);
        Mail::assertSent(NoticeMail::class, fn (NoticeMail $mail) => $mail->hasTo('bye@example.com'));
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
    }

    public function test_the_last_administrator_cannot_delete_their_account(): void
    {
        $admin = UserFactory::new()->admin()->create(['password' => 'correct-horse-9']);

        Livewire::actingAs($admin)->test(AccountPage::class)->set('confirmDelete', true)->set('deletePassword', 'correct-horse-9')->call('delete')->assertHasErrors('deletePassword');
        $this->assertNotNull(User::query()->find($admin->id));
    }
}
