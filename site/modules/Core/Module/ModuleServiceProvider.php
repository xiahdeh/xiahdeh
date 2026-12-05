<?php

namespace Modules\Core\Module;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Core\Support\Slots;
use ReflectionClass;
use Throwable;

/**
 * Base class of every module (brick) of the application.
 *
 * A module is a self-contained folder: models, actions, policies, Livewire
 * components, routes, views, translations, migrations, assets and tests.
 * Conventions (all optional, loaded automatically when the folder exists):
 *
 *   resources/views        -> view namespace  "<slug>::"
 *   resources/lang/*.json  -> translations (English source strings)
 *   resources/assets       -> published to public/modules/<slug> by `xiahdeh:assets`
 *   database/migrations    -> migrations
 *   routes/web.php         -> web routes (already inside the "web" middleware group)
 *   routes/api.php         -> JSON API routes, prefixed "api/v1" (stateless, token auth)
 *
 * Isolation rule: a module talks to another module only through its public
 * `Contracts` and `Events` namespaces (enforced by an architecture test), and
 * contributes to other modules' pages through slots (see {@see Slots}).
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    /** Short lowercase identifier, used for view/route/asset namespaces. */
    abstract public static function slug(): string;

    /**
     * Slugs this module needs. `core` is always available and implicit.
     *
     * @return list<string>
     */
    public static function dependencies(): array
    {
        return [];
    }

    final public function register(): void
    {
        $this->guard('register', function (): void {
            $this->registerModule();
        });
    }

    final public function boot(): void
    {
        // A module that failed while registering must not boot half-way.
        if (! $this->app->make(ModuleRegistry::class)->isLoaded(static::slug())) {
            return;
        }

        $this->guard('boot', function (): void {
            $this->bootConventions();
            $this->bootModule();
        });
    }

    /** Bind services, merge config. Runs for every provider before any boot(). */
    protected function registerModule(): void {}

    /** Register Livewire components, policies, listeners, slot contributions. */
    protected function bootModule(): void {}

    /** Absolute path of the module folder (or a file inside it). */
    public function modulePath(string $relative = ''): string
    {
        $dir = dirname((new ReflectionClass($this))->getFileName());

        return $relative === '' ? $dir : $dir.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
    }

    private function bootConventions(): void
    {
        $slug = static::slug();

        if (is_dir($views = $this->modulePath('resources/views'))) {
            $this->loadViewsFrom($views, $slug);
        }
        if (is_dir($lang = $this->modulePath('resources/lang'))) {
            $this->loadJsonTranslationsFrom($lang);
        }
        if (is_dir($migrations = $this->modulePath('database/migrations'))) {
            $this->loadMigrationsFrom($migrations);
        }
        if (is_file($web = $this->modulePath('routes/web.php'))) {
            Route::middleware('web')->group($web);
        }
        if (is_file($api = $this->modulePath('routes/api.php'))) {
            Route::middleware('api')->prefix('api/v1')->name("api.{$slug}.")->group($api);
        }
    }

    /**
     * In local/testing a broken module must be loud. In production it is
     * reported and skipped so the other modules keep serving requests.
     */
    private function guard(string $phase, callable $callback): void
    {
        if ($this->app->environment('local', 'testing')) {
            $callback();

            return;
        }

        try {
            $callback();
        } catch (Throwable $e) {
            $this->app->make(ModuleRegistry::class)->fail(static::slug(), $e);
            report($e);
        }
    }
}
