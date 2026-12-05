<?php

namespace Modules\Core\Support;

use Closure;

/**
 * GDPR plumbing shared by every module: what a module knows about a user (export) and what it must remove when the user
 * leaves (erase). Each module registers its own in its provider; the account module runs them all, so deleting an account
 * never depends on which modules are installed.
 *
 *   $data->add('notifications', exporter: fn ($user) => ['data' => [...]], eraser: fn ($user) => ...);
 */
final class PersonalData
{
    /** @var array<string, Closure(object): array{data: array<string, mixed>}> */
    private array $exporters = [];

    /** @var array<string, array{priority: int, run: Closure(object): void}> */
    private array $erasers = [];

    public function add(string $module, ?callable $exporter = null, ?callable $eraser = null, int $priority = 100): void
    {
        if ($exporter) {
            $this->exporters[$module] = Closure::fromCallable($exporter);
        }
        if ($eraser) {
            $this->erasers[$module] = ['priority' => $priority, 'run' => Closure::fromCallable($eraser)];
        }
    }

    /** @return array<string, array{data: array<string, mixed>}> */
    public function export(object $user): array
    {
        $out = [];
        foreach ($this->exporters as $module => $exporter) {
            $out[$module] = $exporter($user);
        }

        return $out;
    }

    /** Runs every eraser (lowest priority number first). The account module deletes the user last. */
    public function erase(object $user): void
    {
        $erasers = $this->erasers;
        uasort($erasers, fn (array $a, array $b) => $a['priority'] <=> $b['priority']);
        foreach ($erasers as $eraser) {
            ($eraser['run'])($user);
        }
    }
}
