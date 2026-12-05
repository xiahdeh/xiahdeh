<?php

namespace Modules\Admin\Tests;

use Modules\Admin\Domain\Support\Check;
use Modules\Admin\Domain\Support\SystemStatus;
use Modules\Admin\Domain\Updates\EngineUpdater;
use Modules\Admin\Domain\Updates\LaravelSiteOperations;
use Tests\TestCase;

/** The site only ASKS the server's engine updater (a file in a folder) and shows what it answered. */
class EngineUpdaterTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'xiahdeh-engine-updates-'.uniqid();
        mkdir($this->dir.DIRECTORY_SEPARATOR.'trigger', 0777, true);
        config(['xiahdeh.update.engine_dir' => $this->dir]);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/trigger/*') ?: [] as $file) {
            unlink($file);
        }
        @unlink($this->dir.'/status.json');
        @rmdir($this->dir.'/trigger');
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function writeStatus(array $status): void
    {
        file_put_contents($this->dir.'/status.json', json_encode($status));
    }

    private function line(): ?Check
    {
        foreach (app(SystemStatus::class)->sections() as $checks) {
            foreach ($checks as $check) {
                if ($check->label === __('Engine updates')) {
                    return $check;
                }
            }
        }

        return null;
    }

    public function test_a_request_is_an_empty_file_in_the_trigger_folder(): void
    {
        $this->assertTrue(app(EngineUpdater::class)->request());

        $files = glob($this->dir.'/trigger/*') ?: [];
        $this->assertCount(1, $files);
        $this->assertSame(0, filesize($files[0]), 'nothing is written in it: the server reads nothing from it');
    }

    public function test_without_the_folder_nothing_is_asked_and_nothing_is_shown(): void
    {
        config(['xiahdeh.update.engine_dir' => null]);

        $this->assertFalse(app(EngineUpdater::class)->request());
        $this->assertNull(app(EngineUpdater::class)->status());
        $this->assertNull($this->line(), 'a development copy has no such line');
    }

    public function test_an_installed_release_asks_the_server_for_the_matching_engine(): void
    {
        app(LaravelSiteOperations::class)->notify('failed', '2026.12.04', '2026.12.05', 'x');
        $this->assertSame([], glob($this->dir.'/trigger/*') ?: [], 'a failed update asks for nothing');

        app(LaravelSiteOperations::class)->notify('done', '2026.12.04', '2026.12.05', null);
        $this->assertCount(1, glob($this->dir.'/trigger/*') ?: []);
    }

    public function test_the_page_shows_what_the_updater_did_last(): void
    {
        $this->assertSame(Check::WARN, $this->line()?->status, 'never ran');

        $this->writeStatus(['checked_at' => time() - 30, 'ok' => true, 'message' => 'Up to date (engine 2026.12.04).', 'current' => '2026.12.04']);
        $this->assertSame(Check::OK, $this->line()?->status);

        $this->writeStatus(['checked_at' => time() - 30, 'ok' => false, 'message' => 'Engine 2026.12.05 did not start healthy.', 'current' => '2026.12.04', 'failed' => '2026.12.05']);
        $this->assertSame(Check::BAD, $this->line()?->status);

        $this->writeStatus(['checked_at' => time() - 3 * EngineUpdater::STALE_SECONDS, 'ok' => true, 'message' => 'Up to date', 'current' => '2026.12.04']);
        $this->assertSame(Check::WARN, $this->line()?->status, 'a stopped updater is noticed');
    }
}
