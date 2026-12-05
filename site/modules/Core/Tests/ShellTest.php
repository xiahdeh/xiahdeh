<?php

namespace Modules\Core\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Accounts\Domain\Factories\UserFactory;
use Tests\TestCase;

/** The desktop side menu and the sections made of tabs (Settings, Administration). */
class ShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_side_menu_lists_the_sections_of_the_modules_and_marks_the_current_one(): void
    {
        $html = $this->actingAs(UserFactory::new()->create())->get(route('scans.create'))->assertOk()->getContent();

        $this->assertStringContainsString('class="sidenav"', $html);
        foreach (['New scan', 'My scans', 'Settings'] as $label) {
            $this->assertStringContainsString('<span class="sidenav__label">'.$label.'</span>', $html, "{$label} is in the side menu");
        }
        $this->assertStringNotContainsString('<span class="sidenav__label">Administration</span>', $html, 'administrators only');
        $this->assertMatchesRegularExpression('#class="is-active"[^>]*aria-current="page"[^>]*>\s*<svg[^>]*>.*?</svg>\s*<span class="sidenav__label">New scan</span>#s', $html);
    }

    public function test_the_home_page_leads_to_the_scan_form_or_to_sign_in(): void
    {
        $this->get('/')->assertRedirect(route('login'));
        $this->actingAs(UserFactory::new()->create())->get('/')->assertRedirect(route('scans.create'));
    }

    public function test_settings_open_on_the_account_tab(): void
    {
        $user = UserFactory::new()->create();

        $this->actingAs($user)->get(route('settings'))->assertRedirect(route('account.settings'));
        $this->actingAs($user)->get(route('account.settings'))->assertOk()->assertSee('My account');
    }

    public function test_the_administration_is_for_administrators_only(): void
    {
        $this->actingAs(UserFactory::new()->create())->get(route('administration'))->assertForbidden();
        $this->actingAs(UserFactory::new()->create())->get(route('admin.users'))->assertForbidden();

        $admin = UserFactory::new()->admin()->create();
        $this->actingAs($admin)->get(route('administration'))->assertRedirect(route('admin.system'));
        $this->actingAs($admin)->get(route('admin.users'))->assertOk()->assertSee('Users');
        $this->actingAs($admin)->get(route('admin.journal'))->assertOk();
    }
}
