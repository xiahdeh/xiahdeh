<?php

namespace Modules\Core\Support;

use Closure;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * Named extension points of a page.
 *
 * The module that owns a page declares a slot (`<x-ui::slot name="scan.sections" :context="[...]"/>`
 * or `Slots::render()`), and any other module contributes to it from its own provider:
 *
 *     $slots->add('scan.sections', 'livewire:scans.panel', priority: 40);
 *     $slots->add('scan.card.signals', 'scans::card-signal', when: fn ($ctx) => ...);
 *
 * The owner never imports the contributors, so a contributor can be removed or can
 * crash without touching the page: each contribution is rendered in its own
 * try/catch and a failing one simply renders nothing (and is reported).
 */
final class Slots
{
    /** @var array<string, list<array{target: string, priority: int, when: ?Closure, module: ?string}>> */
    private array $contributions = [];

    /** When true, exceptions are rethrown (used by tests). */
    public bool $rethrow = false;

    /**
     * @param  string  $target  a view name ("xiahdehs::card") or a Livewire component ("livewire:scans.panel")
     * @param  ?Closure(array<string, mixed>): bool  $when
     */
    public function add(string $slot, string $target, int $priority = 100, ?Closure $when = null, ?string $module = null): void
    {
        $this->contributions[$slot][] = compact('target', 'priority', 'when', 'module');
    }

    /** @param array<string, mixed> $context */
    public function render(string $slot, array $context = []): HtmlString
    {
        $items = $this->contributions[$slot] ?? [];
        usort($items, fn (array $a, array $b) => $a['priority'] <=> $b['priority']);

        $html = '';
        foreach ($items as $i => $item) {
            if ($item['when'] !== null && ! $item['when']($context)) {
                continue;
            }

            try {
                $html .= $this->renderTarget($item['target'], $context, $slot.'-'.$i.'-'.($context['key'] ?? ''));
            } catch (Throwable $e) {
                if ($this->rethrow) {
                    throw $e;
                }
                report($e);
                if (config('app.debug')) {
                    $html .= '<div class="slot-error" role="alert">'.e($slot.' / '.$item['target'].': '.$e->getMessage()).'</div>';
                }
            }
        }

        return new HtmlString($html);
    }

    public function has(string $slot): bool
    {
        return ! empty($this->contributions[$slot]);
    }

    /** @return array<string, list<array{target: string, priority: int, module: ?string}>> */
    public function describe(): array
    {
        return array_map(
            fn (array $items) => array_map(fn (array $i) => [
                'target' => $i['target'], 'priority' => $i['priority'], 'module' => $i['module'],
            ], $items),
            $this->contributions,
        );
    }

    /** @param array<string, mixed> $context */
    private function renderTarget(string $target, array $context, string $key): string
    {
        if (str_starts_with($target, 'livewire:')) {
            return Blade::render(
                '<livewire:'.substr($target, 9).' :context="$context" :key="$key" />',
                ['context' => $context, 'key' => $key],
            );
        }

        return view($target, ['context' => $context])->render();
    }
}
