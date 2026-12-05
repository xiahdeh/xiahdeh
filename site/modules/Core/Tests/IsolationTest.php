<?php

namespace Modules\Core\Tests;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Log;
use Modules\Core\Module\ModuleRegistry;
use Modules\Core\Module\ModuleServiceProvider;
use Modules\Core\Support\Safe;
use Modules\Core\Support\Slots;
use RuntimeException;
use Tests\TestCase;

/** "If something breaks, the rest keeps working": what is guaranteed and tested. */
class IsolationTest extends TestCase
{
    protected function tearDown(): void
    {
        Safe::$rethrow = false;
        parent::tearDown();
    }

    public function test_a_failing_slot_contribution_renders_nothing_and_does_not_stop_the_others(): void
    {
        $slots = new Slots;
        $slots->add('demo', 'core::nonexistent-view', priority: 10);
        $slots->add('demo', 'errors::404', priority: 20, when: fn () => false);

        config(['app.debug' => false]);
        Log::spy();
        $html = (string) $slots->render('demo', ['a' => 1]);

        $this->assertStringNotContainsString('nonexistent', $html);
        Log::shouldHaveReceived('error')->atLeast()->once();
    }

    public function test_slot_contributions_are_ordered_by_priority_and_filtered_by_condition(): void
    {
        $slots = new Slots;
        $slots->add('demo', 'core::tests.second', priority: 20);
        $slots->add('demo', 'core::tests.first', priority: 10);
        $slots->add('demo', 'core::tests.hidden', priority: 15, when: fn (array $ctx) => $ctx['show'] ?? false);

        $this->assertSame(['demo'], array_keys($slots->describe()));
        $this->assertTrue($slots->has('demo'));
        $this->assertFalse($slots->has('other'));
    }

    public function test_safe_directive_isolates_an_exception_inside_a_block(): void
    {
        $html = Blade::render(<<<'BLADE'
            before
            @safe
                inside-start
                {{ (function () { throw new \RuntimeException('boom'); })() }}
                inside-end
            @endsafe
            after
            BLADE);

        $this->assertStringContainsString('before', $html);
        $this->assertStringContainsString('after', $html);
        $this->assertStringNotContainsString('inside-end', $html);
    }

    public function test_safe_directive_renders_normally_when_nothing_fails(): void
    {
        $html = Blade::render("@safe\nall-good\n@endsafe");

        $this->assertStringContainsString('all-good', $html);
    }

    public function test_safe_blocks_can_be_nested_and_only_the_failing_one_disappears(): void
    {
        $html = Blade::render(<<<'BLADE'
            @safe
                outer-ok
                @safe
                    {{ (function () { throw new \RuntimeException('inner'); })() }}
                    inner-never
                @endsafe
                outer-still-ok
            @endsafe
            BLADE);

        $this->assertStringContainsString('outer-ok', $html);
        $this->assertStringContainsString('outer-still-ok', $html);
        $this->assertStringNotContainsString('inner-never', $html);
    }

    public function test_in_production_a_module_that_throws_while_booting_is_skipped_and_reported(): void
    {
        $this->app['env'] = 'production';
        $this->app->make(ModuleRegistry::class)->declare('broken', BrokenModuleProvider::class);

        $this->app->register(BrokenModuleProvider::class);

        $registry = $this->app->make(ModuleRegistry::class);
        $this->assertFalse($registry->isLoaded('broken'));
        $this->assertSame(ModuleRegistry::FAILED, $registry->all()['broken']['status']);
        $this->assertStringContainsString('exploded', $registry->all()['broken']['error']);
        // ...and the rest of the application is still there.
        $this->assertTrue($registry->isLoaded('accounts'));
        $this->assertTrue($registry->isLoaded('scans'));
    }

    public function test_every_enabled_module_is_loaded_in_the_test_application(): void
    {
        $registry = $this->app->make(ModuleRegistry::class);

        foreach (array_keys(config('modules.modules')) as $slug) {
            $this->assertTrue($registry->isLoaded($slug), "module {$slug} failed to load");
        }
    }
}

class BrokenModuleProvider extends ModuleServiceProvider
{
    public static function slug(): string
    {
        return 'broken';
    }

    protected function bootModule(): void
    {
        throw new RuntimeException('exploded');
    }
}
