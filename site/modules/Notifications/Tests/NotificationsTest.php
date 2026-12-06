<?php

namespace Modules\Notifications\Tests;

use Illuminate\Bus\Queueable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Livewire\Livewire;
use Modules\Accounts\Domain\Factories\UserFactory;
use Modules\Core\Support\Concerns\RespectsPreferences;
use Modules\Core\Support\NotificationCategories;
use Modules\Notifications\Http\Livewire\Bell;
use Modules\Notifications\Http\Livewire\NotificationList;
use Modules\Notifications\Http\Livewire\Preferences;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_channels_follow_the_members_choices_per_category(): void
    {
        $user = UserFactory::new()->create();
        $notification = new SampleNotification;

        $this->assertSame(['database', 'mail'], $notification->via($user), 'default: everything on');

        $user->setNotificationPreference('sample', 'email', false);
        $this->assertSame(['database'], $notification->via($user->fresh()));

        $user->setNotificationPreference('sample', 'app', false);
        $this->assertSame([], $notification->via($user->fresh()), 'no "app" means no bell');
        // Another category is not affected.
        $this->assertTrue($user->fresh()->wantsNotification('other', 'email'));
    }

    public function test_the_bell_entry_is_built_from_the_mail(): void
    {
        $user = UserFactory::new()->create();
        $user->notify(new SampleNotification);

        $data = $user->notifications()->first()->data;
        $this->assertSame('Hello there', $data['title']);
        $this->assertSame('First line', $data['text']);
        $this->assertSame('/analyses', $data['url']);
        $this->assertSame('sample', $data['category']);
    }

    public function test_the_bell_counts_unread_opens_and_marks_read(): void
    {
        $user = UserFactory::new()->create();
        $user->notify(new SampleNotification);
        $user->notify(new SampleNotification);

        $component = Livewire::actingAs($user)->test(Bell::class)->assertSee('Hello there');
        $this->assertSame(2, $user->unreadNotifications()->count());

        $first = $user->notifications()->first();
        $component->call('open', $first->id)->assertRedirect('/analyses');
        $this->assertSame(1, $user->unreadNotifications()->count());

        $component->call('markAllRead');
        $this->assertSame(0, $user->unreadNotifications()->count());
    }

    public function test_only_internal_addresses_are_followed_and_nobody_reads_others_notifications(): void
    {
        $user = UserFactory::new()->create();
        $other = UserFactory::new()->create();
        $user->notify(new SampleNotification('https://evil.example/phish'));
        $other->notify(new SampleNotification);

        Livewire::actingAs($user)->test(Bell::class)
            ->call('open', $user->notifications()->first()->id)
            ->assertRedirect(route('notifications.index'));

        Livewire::actingAs($user)->test(Bell::class)->call('open', $other->notifications()->first()->id)->assertStatus(404);
    }

    public function test_the_notification_page_lists_and_paginates(): void
    {
        $user = UserFactory::new()->create();
        foreach (range(1, 22) as $i) {
            $user->notify(new SampleNotification);
        }

        Livewire::actingAs($user)->test(NotificationList::class)
            ->assertViewHas('hasMore', true)
            ->call('more')
            ->assertViewHas('hasMore', false);
    }

    public function test_the_origin_tabs_only_accept_the_known_scopes_and_start_from_the_first_page(): void
    {
        $page = Livewire::actingAs(UserFactory::new()->create())->test(NotificationList::class);

        $page->call('setScope', 'mine')->assertSet('scope', 'mine');
        $page->call('setScope', 'everything')->assertSet('scope', '');
    }

    public function test_a_member_flips_deletes_and_clears_only_their_own_notifications(): void
    {
        $user = UserFactory::new()->create();
        $other = UserFactory::new()->create();
        $user->notify(new SampleNotification);
        $user->notify(new SampleNotification);
        $other->notify(new SampleNotification);
        $first = $user->notifications()->first();

        $page = Livewire::actingAs($user)->test(NotificationList::class);
        $page->call('toggle', $first->id);
        $this->assertSame(1, $user->unreadNotifications()->count());
        $page->call('toggle', $first->id);
        $this->assertSame(2, $user->unreadNotifications()->count());

        $page->call('markAllRead');
        $this->assertSame(0, $user->unreadNotifications()->count());
        $page->call('markAllUnread');
        $this->assertSame(2, $user->unreadNotifications()->count());

        $page->call('toggle', $other->notifications()->first()->id)->assertStatus(404);
        Livewire::actingAs($user)->test(NotificationList::class)->call('delete', $other->notifications()->first()->id)->assertStatus(404);
        $this->assertSame(1, $other->notifications()->count());

        Livewire::actingAs($user)->test(Bell::class)->call('delete', $first->id);
        $this->assertSame(1, $user->notifications()->count());
        Livewire::actingAs($user)->test(NotificationList::class)->call('deleteAll');
        $this->assertSame(0, $user->notifications()->count());
        $this->assertSame(1, $other->notifications()->count(), 'clearing is scoped to the member');
    }

    public function test_the_nightly_clean_up_removes_old_read_notifications_and_very_old_ones(): void
    {
        $user = UserFactory::new()->create();
        foreach (range(1, 4) as $i) {
            $user->notify(new SampleNotification);
        }
        [$freshUnread, $oldRead, $oldUnread, $ancientUnread] = $user->notifications()->get()->all();
        $oldRead->forceFill(['read_at' => now(), 'created_at' => now()->subDays(40)])->save();
        $oldUnread->forceFill(['created_at' => now()->subDays(40)])->save();
        $ancientUnread->forceFill(['created_at' => now()->subDays(120)])->save();

        $this->artisan('notifications:prune')->assertSuccessful();

        $this->assertEqualsCanonicalizing([$freshUnread->id, $oldUnread->id], $user->notifications()->pluck('id')->all());
    }

    public function test_preferences_are_saved_when_a_switch_is_flipped(): void
    {
        app(NotificationCategories::class)->add('sample', 'Sample', 'A sample category');
        $user = UserFactory::new()->create();

        Livewire::actingAs($user)->test(Preferences::class)
            ->assertSet('prefs.sample.email', true)
            ->set('prefs.sample.email', false)
            ->set('prefs.nonsense.email', false);   // unknown categories are ignored

        $this->assertFalse($user->fresh()->wantsNotification('sample', 'email'));
        $this->assertArrayNotHasKey('nonsense', $user->fresh()->notification_prefs);
    }

    public function test_system_categories_are_for_administrators_only(): void
    {
        $member = UserFactory::new()->create();
        $admin = UserFactory::new()->admin()->create();

        Livewire::actingAs($member)->test(Preferences::class)
            ->assertDontSee('Security advisories')
            ->assertSet('prefs.system_security', null)
            ->set('prefs.system_security.email', false);
        $this->assertArrayNotHasKey('system_security', $member->fresh()->notification_prefs ?? [], 'a member cannot touch a system category');

        Livewire::actingAs($admin)->test(Preferences::class)
            ->assertSee('Security advisories')
            ->assertSee('Updates')
            ->assertSet('prefs.system_security.email', true)
            ->set('prefs.system_security.email', false)
            ->set('prefs.system_updates.app', false);

        $this->assertFalse($admin->fresh()->wantsNotification('system_security', 'email'));
        $this->assertFalse($admin->fresh()->wantsNotification('system_updates', 'app'));
        $this->assertTrue($admin->fresh()->wantsNotification('system_security', 'app'));
    }

    public function test_every_category_is_translated_into_french(): void
    {
        // Categories are registered with English sources and translated when rendered: lang:check cannot see them.
        app()->setLocale('fr');
        $categories = app(NotificationCategories::class);

        foreach ([...$categories->forUsers(), ...$categories->forAdministrators()] as $key => $category) {
            if ($category['label'] !== 'Analyses') {   // the same word in both languages
                $this->assertNotSame($category['label'], __($category['label']), "label of $key");
            }
            $this->assertNotSame($category['description'], __($category['description']), "description of $key");
        }
    }

    public function test_the_bell_is_in_the_top_bar_for_members_only(): void
    {
        $this->actingAs(UserFactory::new()->create())->get(route('scans.index'))->assertSee('title="Notifications"', false);
        auth()->logout();
        $this->get(route('notifications.index'))->assertRedirect(route('login'));
    }
}

class SampleNotification extends Notification
{
    use Queueable;
    use RespectsPreferences;

    public function __construct(private readonly string $url = '/analyses') {}

    public static function category(): string
    {
        return 'sample';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Hello there')->line('First line')->action('Open', $this->url);
    }
}
