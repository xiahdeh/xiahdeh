<?php

namespace Modules\Accounts\Tests;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Modules\Accounts\Domain\Enums\MemberStatus;
use Modules\Accounts\Domain\Factories\UserFactory;
use Modules\Accounts\Http\Livewire\AdminUsers;
use Modules\Accounts\Mail\NoticeMail;
use Tests\TestCase;

/** Administration > Users: the person is told of what concerns their account, with the reason an administrator gave. */
class MembersAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_suspension_signs_the_person_out_and_tells_them_why(): void
    {
        Mail::fake();
        $admin = UserFactory::new()->admin()->create();
        $user = UserFactory::new()->create(['email' => 'ada@example.com']);
        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        Livewire::actingAs($admin)->test(AdminUsers::class)
            ->call('ask', $user->id, 'suspend')->assertSet('askId', $user->id)
            ->set('reason', 'Shared the account with someone else')
            ->call('toggleSuspension', $user->id)
            ->assertSet('askId', null)->assertSet('reason', '')
            ->assertDispatched('toast', type: 'success');

        $this->assertSame(MemberStatus::Suspended, $user->fresh()->status);
        $this->assertDatabaseMissing('sessions', ['id' => 'abc']);
        Mail::assertSent(NoticeMail::class, fn (NoticeMail $mail) => $mail->hasTo('ada@example.com')
            && $mail->title === 'Your account is suspended'
            && in_array('Reason: Shared the account with someone else', $mail->lines, true));
        $this->assertDatabaseHas('admin_logs', ['action' => 'user.suspended', 'subject_label' => 'ada@example.com']);
    }

    public function test_reactivating_tells_the_person_and_needs_no_reason(): void
    {
        Mail::fake();
        $user = UserFactory::new()->suspended()->create(['email' => 'ada@example.com']);

        Livewire::actingAs(UserFactory::new()->admin()->create())->test(AdminUsers::class)->call('toggleSuspension', $user->id);

        $this->assertSame(MemberStatus::Active, $user->fresh()->status);
        Mail::assertSent(NoticeMail::class, fn (NoticeMail $mail) => $mail->hasTo('ada@example.com') && $mail->title === 'Your account is active again');
    }

    public function test_a_refusal_carries_its_reason_and_the_reason_is_limited(): void
    {
        Mail::fake();
        $pending = UserFactory::new()->create(['status' => MemberStatus::Pending, 'email' => 'wait@example.com']);
        $page = Livewire::actingAs(UserFactory::new()->admin()->create())->test(AdminUsers::class)->call('ask', $pending->id, 'reject');

        $page->set('reason', str_repeat('x', 501))->call('reject', $pending->id)->assertHasErrors('reason');
        $this->assertSame(MemberStatus::Pending, $pending->fresh()->status);

        $page->set('reason', 'Not a client')->call('reject', $pending->id)->assertHasNoErrors();
        $this->assertSame(MemberStatus::Rejected, $pending->fresh()->status);
        Mail::assertSent(NoticeMail::class, fn (NoticeMail $mail) => $mail->hasTo('wait@example.com') && in_array('Reason: Not a client', $mail->lines, true));
    }

    public function test_an_unknown_form_cannot_be_opened(): void
    {
        $user = UserFactory::new()->create();

        Livewire::actingAs(UserFactory::new()->admin()->create())->test(AdminUsers::class)->call('ask', $user->id, 'delete-everything')->assertStatus(422);
    }

    public function test_the_sign_in_e_mail_is_changed_and_both_addresses_are_told(): void
    {
        Mail::fake();
        $user = UserFactory::new()->create(['email' => 'old@example.com']);
        UserFactory::new()->create(['email' => 'taken@example.com']);
        DB::table('password_reset_tokens')->insert(['email' => 'old@example.com', 'token' => 'x', 'created_at' => now()]);
        $page = Livewire::actingAs(UserFactory::new()->admin()->create())->test(AdminUsers::class)->call('ask', $user->id, 'email');

        $page->set('newMail', 'taken@example.com')->call('changeEmail', $user->id)->assertHasErrors('newMail');
        $page->set('newMail', 'not-an-address')->call('changeEmail', $user->id)->assertHasErrors('newMail');
        $this->assertSame('old@example.com', $user->fresh()->email);

        $page->set('newMail', 'New@Example.com')->call('changeEmail', $user->id)->assertHasNoErrors();

        $this->assertSame('new@example.com', $user->fresh()->email);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'old@example.com']);
        Mail::assertSent(NoticeMail::class, fn (NoticeMail $mail) => $mail->hasTo('old@example.com'));
        Mail::assertSent(NoticeMail::class, fn (NoticeMail $mail) => $mail->hasTo('new@example.com'));
        $this->assertDatabaseHas('admin_logs', ['action' => 'user.email_changed', 'subject_label' => 'new@example.com']);
    }

    public function test_the_e_mail_form_must_have_been_opened_for_that_account(): void
    {
        $user = UserFactory::new()->create(['email' => 'old@example.com']);

        Livewire::actingAs(UserFactory::new()->admin()->create())->test(AdminUsers::class)->set('newMail', 'new@example.com')->call('changeEmail', $user->id)->assertStatus(422);
        $this->assertSame('old@example.com', $user->fresh()->email);
    }

    public function test_a_password_link_is_sent_to_an_active_account_only(): void
    {
        Notification::fake();
        $active = UserFactory::new()->create();
        $suspended = UserFactory::new()->suspended()->create();
        $page = Livewire::actingAs(UserFactory::new()->admin()->create())->test(AdminUsers::class);

        $page->call('sendPasswordLink', $active->id)->assertDispatched('toast', type: 'success');
        $page->call('sendPasswordLink', $suspended->id)->assertStatus(422);

        Notification::assertSentTo($active, ResetPassword::class);
        Notification::assertNotSentTo($suspended, ResetPassword::class);
        $this->assertDatabaseHas('admin_logs', ['action' => 'user.password_reset_sent']);
    }

    public function test_the_list_is_filtered_by_status_and_counts_each_status(): void
    {
        UserFactory::new()->create(['name' => 'Active Annie']);
        UserFactory::new()->suspended()->create(['name' => 'Suspended Sam']);

        Livewire::actingAs(UserFactory::new()->admin()->create())->test(AdminUsers::class)
            ->assertSee('Active Annie')->assertSee('Suspended Sam')
            ->set('status', 'suspended')->assertSee('Suspended Sam')->assertDontSee('Active Annie')
            ->set('status', 'nonsense')->assertSet('status', '')->assertSee('Active Annie');
    }

    public function test_none_of_it_works_on_your_own_account(): void
    {
        $admin = UserFactory::new()->admin()->create();
        $page = Livewire::actingAs($admin)->test(AdminUsers::class);

        $page->call('ask', $admin->id, 'suspend')->assertHasErrors('search');
        $page->call('sendPasswordLink', $admin->id)->assertHasErrors('search');
        $page->call('toggleSuspension', $admin->id)->assertHasErrors('search');
        $this->assertSame(MemberStatus::Active, $admin->fresh()->status);
    }
}
