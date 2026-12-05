<?php

namespace Modules\Admin\Domain\Updates;

/**
 * What the installer asks of the running site (the parts that are not file copying), so the file logic can be tested
 * on a temporary folder without touching the real site. The real implementation is {@see LaravelSiteOperations}.
 */
interface SiteOperations
{
    public function isDown(): bool;

    /** Puts the site in maintenance mode; returns the secret address that still lets an administrator in, or null. */
    public function maintenanceOn(): ?string;

    public function maintenanceOff(): void;

    /** Empties every cache that could still describe the previous release (configuration, routes, views, events…). */
    public function clearCaches(): void;

    /** Builds the configuration, route, view and event caches again (what php artisan optimize does). False when it failed: the site then simply runs uncached. */
    public function rebuildCaches(): bool;

    /** Runs the pending database migrations of the code now on disk. @throws \Throwable when one fails */
    public function migrate(): void;

    /** A last look at the new release: null when it boots fine, otherwise what is wrong. */
    public function health(): ?string;

    /** Tells the administrators how an update ended. $outcome: done | rolled_back | failed. */
    public function notify(string $outcome, ?string $fromId, ?string $toId, ?string $error): void;
}
