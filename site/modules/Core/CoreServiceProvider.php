<?php

namespace Modules\Core;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Modules\Core\Console\LangCheck;
use Modules\Core\Console\LangExport;
use Modules\Core\Console\ListModules;
use Modules\Core\Console\PublishAssets;
use Modules\Core\Http\Controllers\LivewireScriptController;
use Modules\Core\Http\Middleware\Embeddable;
use Modules\Core\Http\Middleware\NoIndex;
use Modules\Core\Http\Middleware\SecurityHeaders;
use Modules\Core\Http\Middleware\SetLocale;
use Modules\Core\Module\ModuleRegistry;
use Modules\Core\Module\ModuleServiceProvider;
use Modules\Core\Support\Nav;
use Modules\Core\Support\NotificationCategories;
use Modules\Core\Support\PersonalData;
use Modules\Core\Support\Safe;
use Modules\Core\Support\Settings;
use Modules\Core\Support\Slots;
use Modules\Core\Support\Tabs;
use Modules\Core\Support\XiahdehMailChannel;
use ReflectionClass;
use Throwable;

/**
 * The only provider listed in bootstrap/providers.php besides the app's own.
 * It provides the shared kernel (UI kit, layouts, settings, slots, assets) and
 * loads every module declared in config/modules.php.
 */
class CoreServiceProvider extends ServiceProvider
{
    /** Open `@safe` blocks while a template is being compiled (compile-time stack). */
    private static array $safeStack = [];

    private static int $safeCounter = 0;

    public function register(): void
    {
        $this->app->singleton(ModuleRegistry::class);
        $this->app->singleton(Slots::class);
        $this->app->singleton(Nav::class);
        $this->app->singleton(Tabs::class);
        $this->app->singleton(NotificationCategories::class);
        $this->app->singleton(PersonalData::class);
        $this->app->singleton(Settings::class, fn (Application $app) => new Settings($app->make('cache.store')));

        // Branded error pages (403, 404, 419, 429, 500, 503) resolved as "errors::NNN".
        $this->app['config']->set('view.paths', [...(array) config('view.paths'), __DIR__.'/resources/pages']);

        // Livewire full-page components render inside the app layout by default.
        $this->app['config']->set('livewire.component_layout', 'core::layouts.app');
        $this->app['config']->set('livewire.navigate.progress_bar_color', '#117db0');

        $this->registerModules();
    }

    public function boot(Router $router): void
    {
        $this->loadViewsFrom(__DIR__.'/resources/views', 'core');
        $this->loadJsonTranslationsFrom(__DIR__.'/resources/lang');
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');

        // <x-ui::button>, <x-ui::card> ... (anonymous components of the UI kit)
        Blade::anonymousComponentPath(__DIR__.'/resources/views/components', 'ui');

        if ($proxies = config('xiahdeh.trusted_proxies')) {
            TrustProxies::at(in_array($proxies, ['*', '**'], true) ? $proxies : array_map('trim', explode(',', (string) $proxies)));
        }

        // every response: never indexed (the kernel bound to the contract, not a new instance of the class)
        $this->app->make(HttpKernel::class)->pushMiddleware(NoIndex::class);
        $router->pushMiddlewareToGroup('web', SecurityHeaders::class);
        $router->pushMiddlewareToGroup('web', SetLocale::class);
        $router->aliasMiddleware('embeddable', Embeddable::class);
        Livewire::setScriptRoute(fn ($handle, $path) => Route::get($path, LivewireScriptController::class));
        Route::middleware('web')->group(__DIR__.'/routes/web.php');

        // The two sections made of tabs. They show in the side menu only when some module filled them in.
        $nav = $this->app->make(Nav::class);
        $tabs = $this->app->make(Tabs::class);
        $nav->add('side', 'Settings', 'settings', 'cog-6-tooth', priority: 80, pattern: 'tabs:settings', when: fn () => $tabs->first('settings') !== null, module: 'core');
        $nav->add('user', 'Settings', 'settings', 'cog-6-tooth', priority: 20, when: fn () => $tabs->first('settings') !== null, module: 'core');
        $nav->add('side', 'Administration', 'administration', 'wrench-screwdriver', priority: 90, pattern: 'tabs:admin', when: fn () => Gate::allows('moderate') && $tabs->first('admin') !== null, module: 'core');

        // Every notification e-mail goes through the same finish (greeting, signature, preview text, link to the settings).
        $this->app->make(ChannelManager::class)->extend('mail', fn (Application $app) => $app->make(XiahdehMailChannel::class));

        $this->registerSafeDirective();

        // Modules add their translation files while booting. Anything translated before the last module
        // booted would be cached without them (and stay English), so the cache is dropped once everything is up.
        $this->app->booted(fn () => $this->app->make('translator')->setLoaded([]));

        if ($this->app->runningInConsole()) {
            $this->commands([PublishAssets::class, ListModules::class, LangCheck::class, LangExport::class]);
        }

        // Administrators may do everything through policies; members rely on the policies themselves.
        Gate::before(fn ($user) => method_exists($user, 'isAdministrator') && $user->isAdministrator() ? true : null);
    }

    /**
     * Declare, order by dependency, then register every enabled module. A module
     * that is disabled, missing or lacking a dependency is skipped and recorded.
     */
    private function registerModules(): void
    {
        /** @var ModuleRegistry $registry */
        $registry = $this->app->make(ModuleRegistry::class);
        $declared = (array) config('modules.modules', []);
        $disabled = (array) config('modules.disabled', []);

        foreach ($declared as $slug => $provider) {
            $registry->declare($slug, $provider);
            if (class_exists($provider)) {
                $registry->setPath($slug, dirname((new ReflectionClass($provider))->getFileName()));
            }
        }

        $order = [];
        $visit = function (string $slug, array $trail = []) use (&$visit, &$order, $declared): void {
            if (isset($order[$slug]) || ! isset($declared[$slug]) || in_array($slug, $trail, true)) {
                return;
            }
            $provider = $declared[$slug];
            if (class_exists($provider)) {
                foreach ($provider::dependencies() as $dependency) {
                    $visit($dependency, [...$trail, $slug]);
                }
            }
            $order[$slug] = $provider;
        };
        foreach (array_keys($declared) as $slug) {
            $visit($slug);
        }

        foreach ($order as $slug => $provider) {
            if (in_array($slug, $disabled, true)) {
                $registry->disable($slug, 'disabled by XIAHDEH_DISABLED_MODULES');

                continue;
            }
            if (! class_exists($provider) || ! is_subclass_of($provider, ModuleServiceProvider::class)) {
                $registry->fail($slug, "provider {$provider} not found or not a ModuleServiceProvider");

                continue;
            }
            $missing = array_values(array_filter(
                $provider::dependencies(),
                fn (string $dependency) => ! $registry->isLoaded($dependency),
            ));
            if ($missing !== []) {
                $registry->fail($slug, 'missing dependency: '.implode(', ', $missing));

                continue;
            }

            try {
                $this->app->register($provider);
            } catch (Throwable $e) {
                if ($this->app->environment('local', 'testing')) {
                    throw $e;
                }
                $registry->fail($slug, $e);
                report($e);
            }
        }
    }

    /**
     *   @safe
     *       ...anything that may throw...
     *
     *   @endsafe
     *
     * Renders the block in isolation: on failure the exception is reported and
     * the rest of the page is untouched.
     */
    private function registerSafeDirective(): void
    {
        Blade::directive('safe', function (): string {
            $id = ++self::$safeCounter;
            self::$safeStack[] = $id;

            return "<?php \$__safeLevel{$id} = ob_get_level(); ob_start(); try { ?>";
        });

        Blade::directive('endsafe', function (): string {
            $id = array_pop(self::$safeStack) ?? self::$safeCounter;
            $safe = Safe::class;

            return "<?php \$__safeOut{$id} = ob_get_clean(); } catch (\\Throwable \$__safeError{$id}) { "
                ."while (ob_get_level() > \$__safeLevel{$id}) { ob_end_clean(); } "
                ."\$__safeOut{$id} = \\{$safe}::failed(\$__safeError{$id}); } echo \$__safeOut{$id}; ?>";
        });
    }
}
