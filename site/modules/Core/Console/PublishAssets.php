<?php

namespace Modules\Core\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Modules\Core\Module\ModuleRegistry;

/**
 * No Node, no bundler: every module keeps its CSS/JS/fonts/images in
 * `resources/assets`, and this command publishes them to `public/modules/<slug>/`
 * (all *.css concatenated into app.css, all *.js into app.js, the rest copied).
 * Run it on every deploy (the Dockerfile does). Output is git-ignored.
 */
class PublishAssets extends Command
{
    protected $signature = 'xiahdeh:assets {--no-minify : Keep comments and whitespace in the CSS}';

    protected $description = 'Publish the assets of every loaded module to public/modules';

    public function handle(Filesystem $files, ModuleRegistry $registry): int
    {
        $modules = ['core' => dirname(__DIR__)];
        foreach ($registry->loaded() as $slug) {
            if ($path = $registry->pathOf($slug)) {
                $modules[$slug] = $path;
            }
        }

        foreach ($modules as $slug => $path) {
            $source = $path.'/resources/assets';
            if (! is_dir($source)) {
                continue;
            }
            $target = public_path("modules/{$slug}");
            $files->deleteDirectory($target);
            $files->ensureDirectoryExists($target);

            $this->bundle($files, glob($source.'/css/*.css') ?: [], $target.'/app.css', $this->option('no-minify') ? null : $this->minifyCss(...));
            $this->bundle($files, glob($source.'/js/*.js') ?: [], $target.'/app.js', null, ";\n");

            foreach (['fonts', 'img'] as $directory) {
                if (is_dir("{$source}/{$directory}")) {
                    $files->copyDirectory("{$source}/{$directory}", "{$target}/{$directory}");
                }
            }
            $this->components->twoColumnDetail("modules/{$slug}", implode(', ', array_map('basename', glob($target.'/*') ?: [])));
        }

        return self::SUCCESS;
    }

    /** @param list<string> $sources */
    private function bundle(Filesystem $files, array $sources, string $target, ?callable $transform, string $glue = "\n"): void
    {
        if ($sources === []) {
            return;
        }
        sort($sources);
        $content = implode($glue, array_map(fn (string $file) => file_get_contents($file), $sources));
        $files->put($target, $transform ? $transform($content) : $content);
    }

    private function minifyCss(string $css): string
    {
        $css = preg_replace('!/\*.*?\*/!s', '', $css);
        $css = preg_replace('/\s+/', ' ', $css);
        $css = preg_replace('/\s*([{};,])\s*/', '$1', $css);
        $css = str_replace(';}', '}', $css);

        return trim($css);
    }
}
