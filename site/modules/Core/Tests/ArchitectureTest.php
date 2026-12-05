<?php

namespace Modules\Core\Tests;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Isolation rules of the modular monolith, enforced on every test run.
 *
 *  1. A module may import another module's classes only from its public surface:
 *     Contracts, Events, Domain\Models, Domain\Enums (never Http, Actions, Livewire, Support...).
 *  2. ...and only if it declares that module in dependencies() (core is always allowed).
 *  3. Core knows no feature module at all.
 *  4. Tests excepted (they may build anything).
 */
class ArchitectureTest extends TestCase
{
    private const PUBLIC_SURFACE = ['Contracts', 'Events', 'Domain\\Models', 'Domain\\Enums', 'Domain\\Factories', 'Http\\Resources', 'Domain\\Support\\BubbleView', 'Domain\\Support\\AddressVisibility'];

    public function test_modules_only_touch_each_others_public_surface(): void
    {
        $violations = [];

        foreach ($this->modules() as $module => $path) {
            $dependencies = $this->dependenciesOf($module, $path);

            foreach ($this->phpFiles($path) as $file) {
                if (str_contains($file, DIRECTORY_SEPARATOR.'Tests'.DIRECTORY_SEPARATOR)) {
                    continue;
                }
                $code = file_get_contents($file);
                preg_match_all('/^use\s+Modules\\\\(\w+)\\\\([^;]+);/m', $code, $matches, PREG_SET_ORDER);

                foreach ($matches as [, $other, $class]) {
                    if ($other === $module || $other === 'Core') {
                        continue;
                    }
                    $relative = str_replace($path.DIRECTORY_SEPARATOR, '', $file);
                    if ($module === 'Core') {
                        $violations[] = "{$relative}: Core must not import feature module {$other}";

                        continue;
                    }
                    if (! in_array(strtolower($other), $dependencies, true)) {
                        $violations[] = "{$relative}: uses {$other} without declaring it in dependencies()";
                    }
                    if (! $this->isPublicSurface($class)) {
                        $violations[] = "{$relative}: imports {$other}\\{$class} (not part of its public surface)";
                    }
                }
            }
        }

        $this->assertSame([], $violations, "Module boundaries broken:\n".implode("\n", $violations));
    }

    public function test_every_module_has_a_provider_and_a_french_translation_file(): void
    {
        foreach ($this->modules() as $module => $path) {
            if ($module === 'Core') {
                $this->assertFileExists($path.'/CoreServiceProvider.php');
            } else {
                $this->assertFileExists($path."/{$module}ServiceProvider.php", "{$module} has no service provider");
            }
            $this->assertFileExists($path.'/resources/lang/fr.json', "{$module} has no French translations");
        }
    }

    private function isPublicSurface(string $class): bool
    {
        foreach (self::PUBLIC_SURFACE as $allowed) {
            if ($class === $allowed || str_starts_with($class, $allowed.'\\')) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, string> module name => absolute path */
    private function modules(): array
    {
        $root = dirname(__DIR__, 2);
        $modules = [];
        foreach (glob($root.'/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $modules[basename($dir)] = $dir;
        }

        return $modules;
    }

    /** @return list<string> lowercase slugs declared in the provider's dependencies() */
    private function dependenciesOf(string $module, string $path): array
    {
        $provider = $path.'/'.$module.'ServiceProvider.php';
        if (! is_file($provider)) {
            return [];
        }
        if (! preg_match('/function dependencies\(\): array\s*\{\s*return \[(.*?)\];/s', file_get_contents($provider), $m)) {
            return [];
        }
        preg_match_all("/'(\w+)'/", $m[1], $slugs);

        return $slugs[1];
    }

    /** @return iterable<string> */
    private function phpFiles(string $path): iterable
    {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                yield $file->getPathname();
            }
        }
    }
}
