<?php

namespace Modules\Core\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Accounts\Domain\Factories\UserFactory;
use Tests\TestCase;

/** TranslationsTest checks the files; this one checks that they are really loaded and used by the pages. */
class FrenchLocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_french_translations_of_every_module_are_active(): void
    {
        app()->setLocale('fr');

        $this->assertSame('Se connecter', __('Log in'));          // core
        $this->assertSame('Mot de passe', __('Password'));        // accounts
        $this->assertSame('Nouvelle analyse', __('New scan'));    // scans
        $this->assertSame('Journal', __('Journal'));              // admin
    }

    public function test_pages_render_in_french_when_the_locale_is_french(): void
    {
        $this->withHeader('Accept-Language', 'fr-FR,fr;q=0.9,en;q=0.5');   // the browser asks for French: nothing else to choose

        $this->get(route('login'))->assertOk()->assertSee('Bon retour')->assertDontSee('Welcome back');

        $this->actingAs(UserFactory::new()->create())
            ->get(route('scans.create'))
            ->assertOk()
            ->assertSee('Nouvelle analyse')
            ->assertSee('Mes analyses')
            ->assertSee('Analyser');
    }
}
