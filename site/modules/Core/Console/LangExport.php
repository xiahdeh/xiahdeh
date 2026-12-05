<?php

namespace Modules\Core\Console;

use Illuminate\Console\Command;
use Modules\Core\Support\TranslationScanner;

/**
 * One file with every text of the application for a language: edit it, and the wording changes everywhere
 * without touching a module. The application loads lang/<code>.json after the modules, so it wins.
 */
class LangExport extends Command
{
    protected $signature = 'xiahdeh:lang:export {locale : language code (fr, en...)} {--force : overwrite lang/<code>.json even when it exists}';

    protected $description = 'Write lang/<code>.json: every text of every module for a language, in one editable file';

    public function handle(): int
    {
        $locale = (string) $this->argument('locale');
        $target = lang_path("{$locale}.json");
        if (is_file($target) && ! $this->option('force')) {
            $this->components->error("lang/{$locale}.json exists: your edits would be lost. Use --force to start over.");

            return self::FAILURE;
        }

        // English is the source of the code: its pack is the text itself.
        $pack = $locale === 'en'
            ? array_combine($keys = array_keys(TranslationScanner::used() + TranslationScanner::pack('fr')), $keys)
            : TranslationScanner::pack($locale);
        // Texts the code asks for and nobody translated yet start as their English source, ready to translate.
        foreach (TranslationScanner::used() as $text => $file) {
            $pack[$text] ??= $text;
        }
        ksort($pack, SORT_NATURAL | SORT_FLAG_CASE);

        if (! is_dir(dirname($target))) {
            mkdir(dirname($target), 0775, true);
        }
        file_put_contents($target, json_encode($pack, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
        $this->components->info(count($pack)." texts written to lang/{$locale}.json");

        return self::SUCCESS;
    }
}
