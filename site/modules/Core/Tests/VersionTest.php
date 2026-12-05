<?php

namespace Modules\Core\Tests;

use Modules\Core\Support\Version;
use Tests\TestCase;

class VersionTest extends TestCase
{
    public function test_the_site_and_the_engine_carry_the_same_version(): void
    {
        $site = trim((string) file_get_contents(base_path('VERSION')));
        $engine = json_decode((string) file_get_contents(base_path('../api/package.json')), true)['version'] ?? null;

        $this->assertMatchesRegularExpression(Version::PATTERN, $site);
        $this->assertSame($site, $engine, 'Run bin/version.ps1: one version number for the site and the engine.');
    }
}
