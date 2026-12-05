<?php

namespace Modules\Scans\Domain\Support;

/**
 * Wording of the rules, by language. The engine reports rule ids and measurements only; the titles and the explanations
 * live here (files in resources/catalog, built from the first version's wording by bin/build-catalog.mjs). The
 * GreenIT and Opquast checklists are published under CC BY-SA (rweb.greenit.fr, opquast.com). French fills what a language lacks.
 */
final class Catalog
{
    public const TOOLS = ['greenit', 'opquast'];

    /** @var array<string, mixed> */
    private static array $cache = [];

    /**
     * Titles of the rules and names of the themes of a checklist.
     *
     * @return array{themes: array<string, string>, rules: array<int|string, string>}
     */
    public static function for(string $tool, string $locale): array
    {
        if (! in_array($tool, self::TOOLS, true)) {
            return ['themes' => [], 'rules' => []];
        }
        $data = self::load($tool, $locale);

        return ['themes' => $data['themes'] ?? [], 'rules' => $data['rules'] ?? []];
    }

    /**
     * The explanation of one rule: Opquast (objectives, solutions, controls, url) or GreenIT (description, techniques, validation, ...).
     * The text is HTML limited to p, ul, ol, li, em, strong and code, without attributes (see the builder): it can be printed as it is.
     *
     * @return array<string, string>
     */
    public static function details(string $tool, string $locale, int|string $id): array
    {
        if (! in_array($tool, self::TOOLS, true)) {
            return [];
        }

        return self::load("$tool.details", $locale)[(string) $id] ?? [];
    }

    /** @return array{title: ?string, description: ?string} the axe-core rule in this language (null = not translated: use the report's own text) */
    public static function axe(string $id, string $locale): array
    {
        $data = self::load('axe', $locale);

        return ['title' => $data['rules'][$id] ?? null, 'description' => $data['descriptions'][$id] ?? null];
    }

    /**
     * The sub-pillars each rule of a checklist votes for (rule id => list), the same data the engine uses to score.
     *
     * @return array<int|string, list<string>>
     */
    public static function subPillars(string $tool): array
    {
        return in_array($tool, self::TOOLS, true) ? self::read("$tool.subpillars", 'fr') : [];
    }

    /** What a security header does, in this language. */
    public static function header(string $id, string $locale): ?string
    {
        return self::load('headers', $locale)[$id] ?? null;
    }

    /** @return array<string, mixed> the file for this language, French filling the keys it lacks */
    private static function load(string $name, string $locale): array
    {
        return self::$cache["$name.$locale"] ??= (function () use ($name, $locale): array {
            $fr = self::read($name, 'fr');

            return $locale === 'fr' ? $fr : self::merge(self::read($name, $locale), $fr);
        })();
    }

    /** @return array<string, mixed> */
    private static function read(string $name, string $locale): array
    {
        $file = dirname(__DIR__, 2)."/resources/catalog/$name.$locale.json";
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($data) ? $data : [];
    }

    /**
     * @param  array<string, mixed>  $own
     * @param  array<string, mixed>  $fallback
     * @return array<string, mixed> two levels deep: `rules`, `themes` or per-id entries of $own win, the rest comes from $fallback
     */
    private static function merge(array $own, array $fallback): array
    {
        $merged = $own;
        foreach ($fallback as $key => $value) {
            $merged[$key] = isset($own[$key]) && is_array($own[$key]) && is_array($value) ? $own[$key] + $value : ($own[$key] ?? $value);
        }

        return $merged;
    }
}
