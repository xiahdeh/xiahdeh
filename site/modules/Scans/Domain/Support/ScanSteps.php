<?php

namespace Modules\Scans\Domain\Support;

/**
 * The steps shown while an analysis runs: five readable stages instead of the engine's eight tools. A pillar's stage is over when
 * every tool that feeds it has finished; a tool that feeds two pillars (the page code, read by the eco-design and the quality rules)
 * counts for both. The engine's own step states stay the source: this only groups them for the person watching.
 */
final class ScanSteps
{
    /** The engine tools behind each pillar stage. */
    private const PILLARS = [
        'responsibility' => ['browser', 'page', 'greenit'],
        'performance' => ['psi_mobile', 'psi_desktop'],
        'security' => ['security_headers', 'page', 'gemini', 'opquast'],
    ];

    /**
     * @param  array<string, string>  $states  the engine's state of each tool: pending | running | done | error
     * @return list<array{id: string, label: string, state: string}> state: pending | running | done | error
     */
    public static function stages(array $states, ?string $status): array
    {
        $started = $status === 'done' || array_filter($states, fn ($state) => $state !== 'pending') !== [];

        $stages = [['id' => 'init', 'label' => __('Initialization'), 'state' => $started ? 'done' : ($status === 'running' ? 'running' : 'pending')]];
        foreach ([
            'responsibility' => __('Responsibility analysis'),
            'performance' => __('Performance analysis'),
            'security' => __('Security analysis'),
        ] as $pillar => $label) {
            $stages[] = ['id' => $pillar, 'label' => $label, 'state' => self::group(array_map(fn (string $tool) => $states[$tool] ?? 'pending', self::PILLARS[$pillar]))];
        }
        // The report is put together once every pillar is over.
        $pillarsOver = array_filter($stages, fn (array $stage) => $stage['id'] !== 'init' && in_array($stage['state'], ['done', 'error'], true));
        $stages[] = ['id' => 'report', 'label' => __('Preparing the report'), 'state' => $status === 'done' ? 'done' : (count($pillarsOver) === 3 ? 'running' : 'pending')];

        return $stages;
    }

    /**
     * One state for a group of tools: running as soon as one has started and not all are over; over when all are
     * (an error only if every one failed: the optional tools failing does not stop the analysis).
     *
     * @param  list<string>  $states
     */
    private static function group(array $states): string
    {
        $over = fn (string $state) => in_array($state, ['done', 'error'], true);
        if ($states !== [] && array_filter($states, $over) === $states) {
            return array_filter($states, fn ($state) => $state === 'error') === $states ? 'error' : 'done';
        }

        return array_filter($states, fn ($state) => $state !== 'pending') !== [] ? 'running' : 'pending';
    }
}
