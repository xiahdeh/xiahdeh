<?php

namespace Modules\Core\Support;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Reads the language packs of every module (modules/<Name>/resources/lang/<code>.json) and the texts the code
 * asks for (__() and trans_choice()). Used by the tests and by `xiahdeh:lang:*`.
 */
final class TranslationScanner
{
    public static function modulesPath(): string
    {
        return dirname(__DIR__, 2);
    }

    /** @return list<string> */
    public static function packFiles(string $locale): array
    {
        return glob(self::modulesPath()."/*/resources/lang/{$locale}.json") ?: [];
    }

    /**
     * Every module's pack for a language merged into one (what the application really uses).
     *
     * @return array<string, string>
     */
    public static function pack(string $locale): array
    {
        $merged = [];
        foreach (self::packFiles($locale) as $file) {
            $merged += (array) json_decode((string) file_get_contents($file), true);
        }

        return $merged;
    }

    /**
     * The English source texts the code asks for, with the first file asking.
     *
     * @return array<string, string> text => file relative to modules/
     */
    public static function used(): array
    {
        $modules = self::modulesPath();
        $used = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($modules, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.php') || str_contains($file->getPathname(), DIRECTORY_SEPARATOR.'Tests'.DIRECTORY_SEPARATOR)) {
                continue;
            }
            preg_match_all("/(?:__|trans_choice)\(\s*(?:'((?:[^'\\\\]|\\\\.)*)'|\"((?:[^\"\\\\]|\\\\.)*)\")/s", (string) file_get_contents($file->getPathname()), $matches, PREG_SET_ORDER);
            foreach ($matches as $hit) {
                $key = $hit[1] !== '' ? stripcslashes(str_replace("\\'", "'", $hit[1])) : stripcslashes($hit[2]);
                $used[$key] ??= str_replace($modules.DIRECTORY_SEPARATOR, '', $file->getPathname());
            }
        }

        return $used;
    }

    /**
     * Visible text written straight into a Blade template (outside {{ }}, __() and directives), or in a
     * title/placeholder/aria-label/alt attribute: it can never be translated or reworded from a pack.
     * Acronyms (SIREN, PDF) are ignored.
     *
     * @return list<string> "file :: text"
     */
    public static function hardcoded(): array
    {
        $modules = self::modulesPath();
        $found = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($modules, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $name = str_replace([$modules.DIRECTORY_SEPARATOR, '\\'], ['', '/'], $file->getPathname());
            $src = (string) file_get_contents($file->getPathname());
            $src = preg_replace('/\{\{--.*?--\}\}/s', '', $src);
            $src = preg_replace('/@php.*?@endphp/s', '', (string) $src);
            $src = preg_replace('/<style.*?<\/style>|<script.*?<\/script>|<\?php.*?\?>/s', '', (string) $src);
            $src = preg_replace('/\{!!.*?!!\}|\{\{.*?\}\}/s', '§', (string) $src);
            $src = preg_replace('/@(if|elseif|foreach|forelse|for|while|unless|isset|empty|auth|guest|can|cannot|error|class|props|include|includeIf|section|yield|json|selected|checked|disabled|required|readonly|livewire|stack|push|once|use|extends|safe|endsafe)\b(\s*\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\))?/', '', (string) $src);

            preg_match_all('/>([^<>§@]*[A-Za-z]{3,}[^<>§@]*)</', (string) $src, $texts);
            foreach ($texts[1] as $text) {
                $text = trim((string) preg_replace('/\s+/', ' ', $text));
                // (leftovers of nested directive arguments, such as "profile)", are code, not text)
                if ($text !== '' && ! preg_match('/^[\W\d_]*$/', $text) && ! preg_match('/^[A-Z]{2,8}$/', $text) && ! preg_match('/[$()]|->|::|===/', $text)) {
                    $found[] = "{$name} :: {$text}";
                }
            }
            preg_match_all('/\s(?:title|placeholder|aria-label|alt|label|hint)="([^"{§]*[A-Za-z]{3,}[^"{§]*)"/', (string) $src, $attributes);
            foreach ($attributes[1] as $text) {
                $found[] = "{$name} :: {$text}";
            }
        }

        return $found;
    }

    /**
     * Texts the code asks for that a language does not translate.
     *
     * @return array<string, string> text => file
     */
    public static function missing(string $locale): array
    {
        return array_diff_key(self::used(), self::pack($locale));
    }

    /**
     * The same English text translated differently by two modules (the files are merged: one silently wins).
     *
     * @return list<string>
     */
    public static function conflicts(string $locale): array
    {
        $seen = [];
        $conflicts = [];
        foreach (self::packFiles($locale) as $file) {
            $module = basename(dirname($file, 3));
            foreach ((array) json_decode((string) file_get_contents($file), true) as $key => $value) {
                if (isset($seen[$key]) && $seen[$key][0] !== $value) {
                    $conflicts[] = "{$key}: '{$seen[$key][0]}' ({$seen[$key][1]}) vs '{$value}' ({$module})";
                }
                $seen[$key] = [$value, $module];
            }
        }

        return $conflicts;
    }
}
