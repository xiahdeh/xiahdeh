<?php

namespace Modules\Scans\Domain\Support;

/**
 * Turns the engine's report into what the pages show: per tool, its rules (failed first) with a title in the user's
 * language and the score the tool gives to a sub-pillar; and, for one rule, the explanation of the side panel.
 *
 * A rule is described by a "key" (`tool:id`, or `pagespeed:mobile:id`): short, safe to put in the URL, and enough to
 * find the rule again in the report.
 */
final class ReportData
{
    public const SUB_PILLARS = ['accessibility', 'sobriety', 'efficiency', 'visibility', 'stability', 'conformity'];

    /** The three pillars and their two sub-pillars. */
    public const PILLARS = [
        'responsibility' => ['accessibility', 'sobriety'],
        'performance' => ['efficiency', 'visibility'],
        'security' => ['stability', 'conformity'],
    ];

    public const TOOL_ORDER = ['axe', 'pagespeed', 'ecoindex', 'securityheaders', 'greenit', 'opquast'];

    /** @var array<string, list<string>> the tools whose rules can belong to a sub-pillar (PageSpeed, GreenIT and Opquast tag each rule themselves) */
    private const FIXED_TOOLS = ['accessibility' => ['axe'], 'sobriety' => ['ecoindex'], 'stability' => ['securityheaders']];

    /**
     * What a tool is, in the user's language.
     *
     * @return array{name: string, url: string, text: string}
     */
    public static function toolInfo(string $tool): array
    {
        return match ($tool) {
            'axe' => ['name' => 'Axe', 'url' => 'https://www.deque.com/axe/', 'text' => __('Automated accessibility analysis tool that quickly detects many compliance problems on a web page. It analyses the code of a page and reports in particular errors linked to contrast, forms, content structure or ARIA attributes, based on the WCAG and RGAA standards.')],
            'pagespeed' => ['name' => 'PageSpeed Insights', 'url' => 'https://pagespeed.web.dev/', 'text' => __('Analysis tool that evaluates the performance, accessibility, good practices and search visibility of a web page. It combines real user data and simulated tests to identify the elements that slow down loading or degrade the user experience.')],
            'ecoindex' => ['name' => 'EcoIndex', 'url' => 'https://www.ecoindex.fr/', 'text' => __('Estimates the environmental impact of a page from its size, its number of elements and its requests: water and greenhouse gases per visit.')],
            'securityheaders' => ['name' => __('Security headers'), 'url' => 'https://securityheaders.com/', 'text' => __('The protections a site asks the browser to apply to its visitors, sent by the server in its HTTP headers.')],
            'greenit' => ['name' => 'GreenIT', 'url' => 'https://rweb.greenit.fr/', 'text' => __('Best practices of the Référentiel Web Écoresponsable (rweb.greenit.fr, CC BY-SA). Only the ones a public page can show are checked.')],
            default => ['name' => 'Opquast', 'url' => 'https://www.opquast.com/', 'text' => __('Web quality standard of 245 rules covering accessibility, performance, security, search visibility, eco-design and data protection. Based on verifiable, universal good practices, it helps to analyse and improve the overall quality of a website throughout its life cycle.')],
        };
    }

    /** The sub-pillars a tool judges, for the tabs of the analysis. */
    public static function toolsOf(string $subPillar): array
    {
        return array_values(array_filter(self::TOOL_ORDER, fn (string $tool) => in_array($tool, ['pagespeed', 'greenit', 'opquast'], true) || in_array($tool, self::FIXED_TOOLS[$subPillar] ?? [], true)));
    }

    /**
     * One tool as the pages show it. With a sub-pillar, only its rules (the analysis explorer); without, all of
     * them (the PDF).
     *
     * @param  array<string, mixed>  $report
     * @return ?array{key: string, rules: list<array<string, mixed>>, score: ?int, checked: int, passed: int, failed: int, device: ?string}
     *                                                                                                                                      null when the tool did not run for this scan
     */
    public static function tool(array $report, string $tool, ?string $subPillar, string $locale, string $device = 'mobile'): ?array
    {
        $tools = $report['tools'] ?? [];
        $rules = match ($tool) {
            'axe' => isset($tools['axe']) && ($subPillar === null || $subPillar === 'accessibility') ? self::axeRules($tools['axe'], $locale) : null,
            'ecoindex' => isset($tools['ecoindex']) && ($subPillar === null || $subPillar === 'sobriety') ? [] : null, // measurements, no rules
            'pagespeed' => isset($tools['pagespeedinsights']) ? self::pagespeedRules($tools['pagespeedinsights'], $subPillar, $device) : null,
            'securityheaders' => isset($tools['securityheaders']) && ($subPillar === null || $subPillar === 'stability') ? self::headerRules($tools['securityheaders'], $locale) : null,
            'greenit', 'opquast' => isset($tools[$tool]) ? self::checklistRules($tool, $tools[$tool], $subPillar, $locale) : null,
            default => null,
        };
        if ($rules === null) {
            return null;
        }

        usort($rules, fn (array $a, array $b) => self::rank($a['status']) <=> self::rank($b['status']));
        $passed = count(array_filter($rules, fn (array $r) => $r['status'] === 'passed'));
        $failed = count(array_filter($rules, fn (array $r) => $r['status'] === 'failed'));
        $average = count(array_filter($rules, fn (array $r) => $r['status'] === 'average'));
        $checked = $passed + $failed + $average;
        $neutral = max(count(array_filter($rules, fn (array $r) => $r['status'] === 'neutral')), self::notEvaluated($tool, $tools, $subPillar, $locale, $checked));

        return [
            'key' => $tool,
            'rules' => $rules,
            'score' => self::toolScore($tool, $tools, $subPillar, $device, $checked > 0 ? (int) round($passed * 100 / $checked) : null),
            'checked' => $checked,
            'average' => $average,
            'neutral' => $neutral,
            'total' => $checked + $neutral,
            'passed' => $passed,
            'failed' => $failed,
            'device' => $tool === 'pagespeed' ? $device : null,
        ];
    }

    /**
     * Rules the tool knows but could not judge on this page (GreenIT and Opquast rules that need more than a public page or
     * the AI could say, axe-core's "incomplete" checks). Counted so the reader sees how much was really analysed.
     */
    private static function notEvaluated(string $tool, array $tools, ?string $subPillar, string $locale, int $checked): int
    {
        if ($tool === 'axe') {
            return (int) ($tools['axe']['scores']['incomplete'] ?? 0);
        }
        if (! in_array($tool, ['greenit', 'opquast'], true)) {
            return 0;
        }
        if ($subPillar === null) {
            return max(0, count(Catalog::for($tool, $locale)['rules']) - $checked);
        }
        $known = 0;
        foreach (Catalog::subPillars($tool) as $subPillars) {
            $known += in_array($subPillar, $subPillars, true) ? 1 : 0;
        }

        return max(0, $known - $checked);
    }

    /** The statuses the pages know: a rule the tool did not judge (skipped, incomplete, anything else) is "neutral". */
    private static function status(?string $status): string
    {
        return in_array($status, ['passed', 'failed', 'average'], true) ? $status : 'neutral';
    }

    /**
     * The rules a filter of the explorer lists: "failed" = not respected (failed or to improve), "passed", "neutral" = not evaluated, or all.
     *
     * @param  list<array<string, mixed>>  $rules
     * @return list<array<string, mixed>>
     */
    public static function filter(array $rules, string $filter): array
    {
        $statuses = match ($filter) {
            'passed' => ['passed'],
            'neutral' => ['neutral'],
            'all' => null,
            default => ['failed', 'average'],
        };

        return $statuses === null ? $rules : array_values(array_filter($rules, fn (array $rule) => in_array($rule['status'], $statuses, true)));
    }

    /** failed → average → passed → undecided. */
    private static function rank(string $status): int
    {
        return ['failed' => 0, 'average' => 1, 'passed' => 2][$status] ?? 3;
    }

    /** What a tool "gives": PageSpeed its own category score, EcoIndex its score, the others the share of rules respected. */
    private static function toolScore(string $tool, array $tools, ?string $subPillar, string $device, ?int $share): ?int
    {
        if ($tool === 'ecoindex') {
            return isset($tools['ecoindex']['score']) ? (int) $tools['ecoindex']['score'] : null;
        }
        if ($tool === 'pagespeed') {
            $scores = $tools['pagespeedinsights']['scores'][$device] ?? [];
            $own = $subPillar !== null ? ($scores[$subPillar] ?? null) : ($scores['performance'] ?? null);

            return $own !== null ? (int) $own : $share;
        }

        return $share;
    }

    /** @return list<array<string, mixed>> */
    private static function axeRules(array $axe, string $locale): array
    {
        return array_map(function (array $rule) use ($locale): array {
            $own = Catalog::axe((string) $rule['id'], $locale);

            return [
                'key' => 'axe:'.$rule['id'],
                'tool' => 'axe',
                'id' => $rule['id'],
                'title' => $own['title'] ?? (string) ($rule['title'] ?? $rule['id']),
                'status' => self::status($rule['status'] ?? null),
                'impact' => $rule['impact'] ?? null,
                'count' => (int) ($rule['count'] ?? 0),
            ];
        }, $axe['rules'] ?? []);
    }

    /** @return list<array<string, mixed>> */
    private static function pagespeedRules(array $psi, ?string $subPillar, string $device): array
    {
        $audits = $psi['rules'][$device] ?? [];

        return array_values(array_map(fn (array $audit): array => [
            'key' => "pagespeed:$device:".$audit['id'],
            'tool' => 'pagespeed',
            'id' => $audit['id'],
            'title' => (string) ($audit['title'] ?? $audit['id']),
            'status' => self::status($audit['status'] ?? null),
            'impact' => null,
            'count' => count($audit['details']['items'] ?? []),
        ], array_filter($audits, fn (array $audit) => $subPillar === null || in_array($subPillar, $audit['sub-pillars'] ?? [], true))));
    }

    /** @return list<array<string, mixed>> */
    private static function headerRules(array $headers, string $locale): array
    {
        return array_map(fn (array $rule): array => [
            'key' => 'securityheaders:'.$rule['id'],
            'tool' => 'securityheaders',
            'id' => $rule['id'],
            'title' => (string) $rule['id'],
            'status' => ($rule['present'] ?? false) ? 'passed' : 'failed',
            'impact' => null,
            'count' => 0,
        ], $headers['rules'] ?? []);
    }

    /** @return list<array<string, mixed>> GreenIT or Opquast; a rule the tool could not decide stays in the list as not evaluated */
    private static function checklistRules(string $tool, array $data, ?string $subPillar, string $locale): array
    {
        $titles = Catalog::for($tool, $locale)['rules'];
        $rules = [];
        foreach ($data['rules'] ?? [] as $rule) {
            if ($subPillar !== null && ! in_array($subPillar, $rule['sub-pillars'] ?? [], true)) {
                continue;
            }
            $rules[] = [
                'key' => $tool.':'.$rule['id'],
                'tool' => $tool,
                'id' => $rule['id'],
                'title' => $titles[$rule['id']] ?? '#'.$rule['id'],
                'status' => self::status($rule['status'] ?? null),
                'impact' => null,
                'count' => count(array_filter($rule['details'] ?? [])),
                'ai' => (bool) ($rule['ai'] ?? false),
            ];
        }

        return $rules;
    }

    /**
     * The explanation of one rule, for the side panel. Null when the key does not designate a rule of this report.
     *
     * @param  array<string, mixed>  $report
     * @return ?array{title: string, status: string, tool: string, sections: list<array{label: string, html?: string, text?: string, items?: list<string>}>, facts: list<array{label: string, value: string}>, link: ?array{label: string, url: string}, ai: bool}
     */
    public static function rule(array $report, string $key, string $locale): ?array
    {
        $parts = explode(':', $key);
        $tool = $parts[0];
        $device = $tool === 'pagespeed' ? ($parts[1] ?? 'mobile') : null;
        $id = $tool === 'pagespeed' ? implode(':', array_slice($parts, 2)) : implode(':', array_slice($parts, 1));
        $tools = $report['tools'] ?? [];
        if ($id === '' || ! in_array($tool, self::TOOL_ORDER, true) || ($device !== null && ! in_array($device, ['mobile', 'desktop'], true))) {
            return null;
        }

        return match ($tool) {
            'axe' => self::axeDetail($tools['axe']['rules'] ?? [], $id, $locale),
            'pagespeed' => self::pagespeedDetail($tools['pagespeedinsights']['rules'][$device] ?? [], $id),
            'securityheaders' => self::headerDetail($tools['securityheaders']['rules'] ?? [], $id, $locale),
            'greenit', 'opquast' => self::checklistDetail($tool, $tools[$tool]['rules'] ?? [], $id, $locale),
            default => null,
        };
    }

    /** @param  list<array<string, mixed>>  $rules */
    private static function find(array $rules, string|int $id): ?array
    {
        foreach ($rules as $rule) {
            if ((string) ($rule['id'] ?? '') === (string) $id) {
                return $rule;
            }
        }

        return null;
    }

    private static function axeDetail(array $rules, string $id, string $locale): ?array
    {
        $rule = self::find($rules, $id);
        if ($rule === null) {
            return null;
        }
        $own = Catalog::axe($id, $locale);
        $items = array_map(fn (array $item) => trim(($item['target'] ?? '')."\n".($item['html'] ?? '')), array_slice($rule['items'] ?? [], 0, 10));
        // Deque's rule pages: shown only when the link really points there.
        $url = (string) ($rule['url'] ?? '');

        return [
            'title' => $own['title'] ?? (string) ($rule['title'] ?? $id),
            'status' => self::status($rule['status'] ?? null),
            'tool' => 'axe',
            'sections' => array_values(array_filter([
                ($own['description'] ?? null) ? ['label' => 'description', 'text' => $own['description']] : null,
                $items !== [] ? ['label' => 'elements', 'items' => $items] : null,
            ])),
            'facts' => array_values(array_filter([
                ! empty($rule['impact']) ? ['label' => 'impact', 'value' => (string) $rule['impact']] : null,
                ($rule['count'] ?? 0) > 0 ? ['label' => 'count', 'value' => (string) $rule['count']] : null,
            ])),
            'link' => str_starts_with($url, 'https://dequeuniversity.com/') ? ['label' => 'axe', 'url' => $url] : null,
            'ai' => false,
        ];
    }

    private static function pagespeedDetail(array $audits, string $id): ?array
    {
        $audit = self::find($audits, $id);
        if ($audit === null) {
            return null;
        }
        $items = [];
        foreach (array_slice($audit['details']['items'] ?? [], 0, 10) as $item) {
            $line = trim(implode("\n", array_filter([$item['label'] ?? null, $item['target'] ?? null, $item['url'] ?? null, $item['html'] ?? null], fn ($v) => is_string($v) && $v !== '')));
            if ($line !== '') {
                $items[] = $line;
            }
        }

        return [
            'title' => (string) ($audit['title'] ?? $id),
            'status' => self::status($audit['status'] ?? null),
            'tool' => 'pagespeed',
            'sections' => array_values(array_filter([
                ! empty($audit['description']) ? ['label' => 'description', 'text' => self::plain((string) $audit['description'])] : null,
                $items !== [] ? ['label' => 'elements', 'items' => $items] : null,
            ])),
            'facts' => ! empty($audit['display']) ? [['label' => 'measured', 'value' => (string) $audit['display']]] : [],
            'link' => ['label' => 'pagespeed', 'url' => 'https://developer.chrome.com/docs/lighthouse/overview'],
            'ai' => false,
        ];
    }

    private static function headerDetail(array $rules, string $id, string $locale): ?array
    {
        $rule = self::find($rules, $id);
        if ($rule === null) {
            return null;
        }

        return [
            'title' => $id,
            'status' => ($rule['present'] ?? false) ? 'passed' : 'failed',
            'tool' => 'securityheaders',
            'sections' => Catalog::header($id, $locale) !== null ? [['label' => 'description', 'text' => Catalog::header($id, $locale)]] : [],
            'facts' => ! empty($rule['value']) ? [['label' => 'value', 'value' => mb_substr((string) $rule['value'], 0, 300)]] : [['label' => 'value', 'value' => '—']],
            'link' => null,
            'ai' => false,
        ];
    }

    private static function checklistDetail(string $tool, array $rules, string $id, string $locale): ?array
    {
        $rule = self::find($rules, $id);
        if ($rule === null) {
            return null;
        }
        $explain = Catalog::details($tool, $locale, $id);
        $sections = array_values(array_filter($tool === 'opquast'
            ? [
                ['label' => 'objectives', 'html' => $explain['objectives'] ?? ''],
                ['label' => 'solutions', 'html' => $explain['solutions'] ?? ''],
                ['label' => 'controls', 'html' => $explain['controls'] ?? ''],
            ]
            : [
                ['label' => 'description', 'html' => $explain['description'] ?? ''],
                ['label' => 'techniques', 'html' => $explain['techniques'] ?? ''],
                ['label' => 'validation', 'html' => $explain['validation'] ?? ''],
            ], fn (array $section) => $section['html'] !== ''));

        $facts = [];
        if (isset($rule['value'])) {
            $facts[] = ['label' => 'measured', 'value' => (string) $rule['value'].(isset($rule['limit']) ? ' ('.$rule['limit'].')' : '')];
        }
        foreach (array_slice($rule['details'] ?? [], 0, 5) as $detail) {
            $facts[] = ['label' => 'detail', 'value' => mb_substr((string) $detail, 0, 300)];
        }
        foreach (['impact', 'difficulty', 'priority'] as $fact) {
            if (! empty($explain[$fact])) {
                $facts[] = ['label' => $fact, 'value' => (string) $explain[$fact]];
            }
        }
        $url = (string) ($explain['url'] ?? '');
        $official = $tool === 'opquast' ? 'https://checklists.opquast.com/' : 'https://rweb.greenit.fr/';

        return [
            'title' => Catalog::for($tool, $locale)['rules'][$id] ?? '#'.$id,
            'status' => self::status($rule['status'] ?? null),
            'tool' => $tool,
            'sections' => $sections,
            'facts' => $facts,
            'link' => str_starts_with($url, $official) ? ['label' => $tool, 'url' => $url] : null,
            'ai' => (bool) ($rule['ai'] ?? false),
        ];
    }

    /** A Lighthouse description is Markdown with links: keep the sentence, drop the link syntax. */
    private static function plain(string $markdown): string
    {
        return trim((string) preg_replace('/\s+/', ' ', preg_replace('/\[([^\]]+)\]\([^)]*\)/', '$1', $markdown)));
    }
}
