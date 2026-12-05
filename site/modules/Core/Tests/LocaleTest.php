<?php

namespace Modules\Core\Tests;

use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ViewErrorBag;
use Modules\Accounts\Domain\Factories\UserFactory;
use Tests\TestCase;

/** Language packs: switching, remembering, the central override file, and the accessibility basics of the kit. */
class LocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_switcher_changes_the_language_and_the_choice_is_remembered(): void
    {
        $this->get(route('login').'?lang=fr')->assertRedirect(route('login'));
        $this->assertSame('fr', session('locale'));
        $this->get(route('login'))->assertSee('Bon retour');

        $this->get(route('login').'?lang=en')->assertRedirect(route('login'));
        $this->get(route('login'))->assertSee('Welcome back')->assertSee('lang="en"', false);
    }

    public function test_the_language_follows_the_browser_french_if_it_asks_for_it_and_english_otherwise(): void
    {
        $this->withHeader('Accept-Language', 'fr-CA,fr;q=0.8,en;q=0.5')->get(route('login'))->assertSee('Bon retour');
        $this->flushSession();
        $this->withHeader('Accept-Language', 'de-DE,de;q=0.9')->get(route('login'))->assertSee('Welcome back');
        $this->flushSession();
        $this->withHeader('Accept-Language', 'es,en;q=0.5')->get(route('login'))->assertSee('Welcome back');
        $this->flushSession();
        $this->get(route('login'))->assertSee('Welcome back');   // no preference at all

        // A choice made with the switcher beats the browser.
        $this->get(route('login').'?lang=en');
        $this->withHeader('Accept-Language', 'fr')->get(route('login'))->assertSee('Welcome back');
    }

    public function test_unsupported_languages_are_ignored(): void
    {
        $this->get(route('login').'?lang=xx')->assertOk();
        $this->assertNull(session('locale'));
    }

    public function test_a_members_language_is_saved_and_comes_back_at_sign_in(): void
    {
        $user = UserFactory::new()->create();

        $this->actingAs($user)->get(route('scans.create').'?lang=fr')->assertRedirect(route('scans.create'));
        $this->assertSame('fr', $user->fresh()->locale);
        $this->assertSame('fr', $user->fresh()->preferredLocale(), 'e-mails use it too');

        session()->forget('locale');
        event(new Login('web', $user->fresh(), false));
        $this->assertSame('fr', session('locale'));
    }

    public function test_the_language_switcher_is_in_the_menu_and_on_the_sign_in_page(): void
    {
        $this->get(route('login'))->assertSee('Français')->assertSee('English');
        $this->actingAs(UserFactory::new()->create())->get(route('scans.create'))->assertSee('hreflang="fr"', false);
    }

    public function test_the_central_pack_overrides_the_modules_texts(): void
    {
        $file = lang_path('fr.json');
        $this->assertFileDoesNotExist($file, 'lang/fr.json is a local customisation, not part of the repository');
        $madeDirectory = ! is_dir(dirname($file)) && mkdir(dirname($file), 0775, true);
        file_put_contents($file, json_encode(['New scan' => 'Lancer un audit'], JSON_UNESCAPED_UNICODE));

        try {
            app()->setLocale('fr');
            app('translator')->setLoaded([]);
            $this->assertSame('Lancer un audit', __('New scan'));
            $this->assertSame('Mot de passe', __('Password'), 'everything else still comes from the modules');
        } finally {
            unlink($file);
            if ($madeDirectory) {
                rmdir(dirname($file));
            }
            app('translator')->setLoaded([]);
        }
    }

    public function test_the_page_announces_itself_and_marks_the_current_menu_entry(): void
    {
        $this->actingAs(UserFactory::new()->create())->get(route('scans.create'))
            ->assertSee('aria-current="page"', false)
            ->assertSee('id="announcer"', false)
            ->assertSee('id="content"', false)->assertSee('tabindex="-1"', false);
    }

    public function test_a_field_links_its_hint_and_its_error_to_the_control(): void
    {
        view()->share('errors', new ViewErrorBag);
        $html = Blade::render('<x-ui::field name="email" label="E-mail" hint="Used to sign in" :required="true" />');

        $this->assertStringContainsString('aria-describedby="f-email-hint"', $html);
        $this->assertStringContainsString('id="f-email-hint"', $html);
        $this->assertStringContainsString('aria-required="true"', $html);
        $this->assertStringContainsString('aria-invalid="false"', $html);
    }
}
