<?php

namespace Modules\Core\Tests;

use Modules\Core\Support\Locales;
use Modules\Core\Support\TranslationScanner;
use Tests\TestCase;

/**
 * English is the source of every text; each other configured language (config/xiahdeh.php `locales`) must translate
 * every text the code asks for (__() or trans_choice()) in some module's pack, and no text twice differently.
 */
class TranslationsTest extends TestCase
{
    public function test_every_translatable_string_has_a_translation_in_every_language(): void
    {
        $this->assertNotSame([], Locales::translated(), 'at least one translated language is expected');

        foreach (Locales::translated() as $locale) {
            $this->assertNotSame([], TranslationScanner::packFiles($locale), "no language pack found for '{$locale}'");
            $missing = TranslationScanner::missing($locale);
            $this->assertSame([], $missing, "Missing '{$locale}' translations (php artisan xiahdeh:lang:check {$locale}):\n".implode("\n", array_map(fn ($k, $f) => "  {$k}  ({$f})", array_keys($missing), $missing)));
        }
    }

    /** A text typed straight into a template cannot be translated or reworded from a language pack. */
    public function test_no_visible_text_is_hardcoded_in_templates(): void
    {
        $this->assertSame([], TranslationScanner::hardcoded(), "Wrap these in __() so they live in the language packs:\n".implode("\n", TranslationScanner::hardcoded()));
    }

    public function test_packs_are_valid_json(): void
    {
        foreach (Locales::translated() as $locale) {
            foreach (TranslationScanner::packFiles($locale) as $file) {
                $this->assertIsArray(json_decode((string) file_get_contents($file), true), "{$file} is not valid JSON");
            }
        }
    }

    /**
     * The files are merged into one dictionary: the same English key translated differently in two modules
     * means one of them is silently wrong (one gender, one capital letter). Give the second use its own key.
     */
    public function test_no_key_is_translated_two_different_ways(): void
    {
        foreach (Locales::translated() as $locale) {
            $conflicts = TranslationScanner::conflicts($locale);
            $this->assertSame([], $conflicts, "Conflicting '{$locale}' translations:\n".implode("\n", $conflicts));
        }
    }
}
