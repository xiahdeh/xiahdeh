<?php

namespace Modules\Core\Console;

use Illuminate\Console\Command;
use Modules\Core\Support\Locales;
use Modules\Core\Support\TranslationScanner;

class LangCheck extends Command
{
    protected $signature = 'xiahdeh:lang:check {locale? : a language code; all translated languages when omitted}';

    protected $description = 'List the texts of the code a language pack does not translate yet (exit code 1 when some are missing)';

    public function handle(): int
    {
        $locales = $this->argument('locale') ? [(string) $this->argument('locale')] : Locales::translated();
        $failed = false;

        foreach ($locales as $locale) {
            $missing = TranslationScanner::missing($locale);
            $conflicts = TranslationScanner::conflicts($locale);
            $this->components->info(sprintf('%s: %d texts in the code, %d missing, %d conflicting', $locale, count(TranslationScanner::used()), count($missing), count($conflicts)));
            foreach ($missing as $text => $file) {
                $this->line("  missing  {$text}  ({$file})");
            }
            foreach ($conflicts as $conflict) {
                $this->line("  conflict {$conflict}");
            }
            $failed = $failed || $missing !== [] || $conflicts !== [];
        }

        $hardcoded = TranslationScanner::hardcoded();
        if ($hardcoded !== []) {
            $this->components->warn(count($hardcoded).' text(s) typed straight into a template (cannot be translated):');
            foreach ($hardcoded as $line) {
                $this->line("  hardcoded  {$line}");
            }
        }

        return $failed || $hardcoded !== [] ? self::FAILURE : self::SUCCESS;
    }
}
