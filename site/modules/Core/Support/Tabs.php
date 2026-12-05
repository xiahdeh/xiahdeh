<?php

namespace Modules\Core\Support;

use Closure;

/**
 * Tabs of a page that several modules fill, like the sections of "Settings" or "Administration". Each tab is a page of
 * its own (a route); the page renders the strip with `<x-ui::tabs group="settings" />`. A module adds its tab from its
 * provider and the shell never knows which module it comes from. A tab hidden by `$when` (e.g. administrators only) is
 * simply absent.
 */
final class Tabs
{
    /** @var array<string, list<array<string, mixed>>> */
    private array $tabs = [];

    /**
     * @param  string  $group  "settings" | "admin"
     * @param  string  $label  English source string (translated when rendered)
     * @param  ?string  $pattern  route-name pattern that marks the tab active (default: the route itself)
     * @param  ?Closure(): bool  $when
     */
    public function add(string $group, string $label, string $route, int $priority = 100, ?string $pattern = null, ?Closure $when = null, ?string $module = null): void
    {
        $this->tabs[$group][] = compact('label', 'route', 'priority', 'pattern', 'when', 'module');
    }

    /** @return list<array<string, mixed>> */
    public function tabs(string $group): array
    {
        $tabs = array_values(array_filter($this->tabs[$group] ?? [], fn (array $tab) => $tab['when'] === null || ($tab['when'])()));
        usort($tabs, fn (array $a, array $b) => $a['priority'] <=> $b['priority']);

        return $tabs;
    }

    /** The first tab of a group: where a bare "/reglages" or "/administration" goes. */
    public function first(string $group): ?array
    {
        return $this->tabs($group)[0] ?? null;
    }
}
