<?php

namespace Modules\Core\Support;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Throwable;

/**
 * Navigation entries contributed by modules ("main" = top bar / tab bar, "user" = avatar menu).
 * The shell renders them without knowing which module they come from.
 */
final class Nav
{
    /** @var array<string, list<array<string, mixed>>> */
    private array $items = [];

    /**
     * @param  string  $zone  "side" (desktop side menu) | "main" (top bar, tablet) | "tabbar" (phones and tablets) | "user" (avatar menu)
     * @param  string  $label  English source string (translated when rendered)
     * @param  ?string  $pattern  route-name pattern that marks the entry active, e.g. "bubbles.*"
     * @param  ?Closure(): bool  $when
     * @param  ?string  $badge  name of a Livewire component that renders a live counter next to the entry
     */
    public function add(string $zone, string $label, string $route, string $icon, int $priority = 100, ?string $pattern = null, ?Closure $when = null, ?string $module = null, ?string $badge = null): void
    {
        $this->items[$zone][] = compact('label', 'route', 'icon', 'priority', 'pattern', 'when', 'module', 'badge');
    }

    /**
     * Is this entry the page being shown? The pattern is a route-name pattern, several separated by "|", or
     * "tabs:<group>" (any tab of that section, see {@see Tabs}); without one, the entry's own route.
     *
     * @param  array<string, mixed>  $item
     */
    public function isActive(array $item): bool
    {
        $pattern = (string) ($item['pattern'] ?? $item['route']);
        if (str_starts_with($pattern, 'tabs:')) {
            foreach (app(Tabs::class)->tabs(substr($pattern, 5)) as $tab) {
                if (self::matches($tab['pattern'] ?? $tab['route'])) {
                    return true;
                }
            }

            return false;
        }

        return self::matches($pattern);
    }

    /** Does the current route match one of these route-name patterns (separated by "|")? */
    public static function matches(string $pattern): bool
    {
        $name = self::currentRouteName();

        return $name !== null && Str::is(explode('|', $pattern), $name);
    }

    /**
     * Name of the page being shown. During a Livewire update (a filter, a tab inside the page) the request is Livewire's
     * own route, so the page's route is found again from the address the component was loaded from.
     */
    private static function currentRouteName(): ?string
    {
        $name = request()->route()?->getName();
        if (Livewire::isLivewireRequest()) {
            try {
                $name = app('router')->getRoutes()->match(Request::create('/'.ltrim(Livewire::originalPath(), '/'), Livewire::originalMethod()))->getName();
            } catch (Throwable) {
                // unknown address: no entry is lit
            }
        }

        return $name;
    }

    /** @return list<array<string, mixed>> */
    public function items(string $zone): array
    {
        $items = array_values(array_filter(
            $this->items[$zone] ?? [],
            fn (array $item) => $item['when'] === null || ($item['when'])(),
        ));
        usort($items, fn (array $a, array $b) => $a['priority'] <=> $b['priority']);

        return $items;
    }
}
