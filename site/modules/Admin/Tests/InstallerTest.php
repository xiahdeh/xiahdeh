<?php

namespace Modules\Admin\Tests;

use Modules\Admin\Domain\Updates\Installer;
use Modules\Admin\Domain\Updates\ReleaseArchive;
use Modules\Admin\Domain\Updates\ReleaseSignature;
use Modules\Admin\Domain\Updates\UpdatePaths;
use Modules\Admin\Domain\Updates\UpdateRefused;
use Modules\Admin\Domain\Updates\UpdateState;
use Modules\Admin\Tests\Support\FakeSiteOperations;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/** The installer on a throw-away folder: signed releases go in, anything else is refused, failures put the old release back. */
class InstallerTest extends TestCase
{
    private const OLD = '2026.01.01.0100';

    private const NEW = '2026.02.01.0100';

    private string $dir;

    private string $site;

    private UpdatePaths $paths;

    private UpdateState $state;

    private FakeSiteOperations $ops;

    private string $private;

    private string $public;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'xiahdeh-installer-'.bin2hex(random_bytes(4));
        $this->site = $this->dir.'/site';
        mkdir($this->site.'/app', 0777, true);
        mkdir($this->site.'/storage', 0777, true);
        mkdir($this->site.'/bootstrap/cache', 0777, true);

        file_put_contents($this->site.'/artisan', 'artisan v1');
        file_put_contents($this->site.'/app/a.php', 'a v1');
        file_put_contents($this->site.'/app/old.php', 'old file');
        file_put_contents($this->site.'/.env', 'SECRET=mine');
        file_put_contents($this->site.'/storage/data.txt', 'member data');
        file_put_contents($this->site.'/bootstrap/cache/config.php', 'cached config');
        file_put_contents($this->site.'/release.json', json_encode(['id' => self::OLD, 'type' => 'minor']));

        $this->paths = new UpdatePaths($this->dir.'/updates');
        $this->paths->ensure();
        file_put_contents($this->paths->installedFilesFile(), json_encode(['artisan', 'app/a.php', 'app/old.php', 'release.json']));
        $this->state = new UpdateState($this->paths);
        $this->ops = new FakeSiteOperations;
        [$this->private, $this->public] = ReleaseSignature::generateKeyPair(2048);
    }

    protected function tearDown(): void
    {
        $this->remove($this->dir);
    }

    private function installer(?string $publicKey = null): Installer
    {
        return new Installer($this->paths, $this->state, $this->ops, new ReleaseSignature($publicKey ?? $this->public), $this->site);
    }

    /** @param array<string, string> $files @param ?string $privateKey signs with another key when given */
    private function release(string $id = self::NEW, array $files = [], string $type = 'minor', ?string $privateKey = null, bool $queue = true): void
    {
        $files += ['artisan' => 'artisan v2', 'app/a.php' => 'a v2', 'app/new.php' => 'new file'];
        $zip = new ZipArchive;
        $zip->open($this->paths->packagePath($id), ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->addFromString('release.json', json_encode(['id' => $id, 'type' => $type]));
        $zip->close();
        file_put_contents($this->paths->signaturePath($id), ReleaseSignature::sign($this->paths->packagePath($id), $id, $type, $privateKey ?? $this->private));

        if ($queue) {
            $this->queue($id, $type);
        }
    }

    private function queue(string $id, string $type = 'minor', string $command = 'install'): void
    {
        $this->state->change(fn (array $s) => [...$s, 'status' => UpdateState::QUEUED, 'command' => $command, 'target' => ['id' => $id, 'type' => $type]]);
    }

    private function read(string $file): string
    {
        return (string) @file_get_contents($this->site.'/'.$file);
    }

    public function test_a_signed_release_is_installed_in_two_steps(): void
    {
        $this->release(files: ['.env' => 'SECRET=evil', 'storage/evil.txt' => 'evil', 'bootstrap/cache/config.php' => 'evil']);

        $this->assertSame('applied', $this->installer()->tick());
        $this->assertSame(UpdateState::APPLIED, $this->state->status());
        $this->assertSame('a v2', $this->read('app/a.php'));
        $this->assertSame('new file', $this->read('app/new.php'));
        $this->assertSame('artisan v2', $this->read('artisan'));
        $this->assertFileDoesNotExist($this->site.'/app/old.php', 'a file the new release no longer has is removed');
        $this->assertSame(self::NEW, $this->installer()->currentId());
        $this->assertFileDoesNotExist($this->site.'/bootstrap/cache/config.php', 'the old cached configuration is dropped');
        $this->assertTrue($this->ops->down, 'maintenance stays on until the second step');
        $this->assertSame('https://site.test/secret', $this->state->get()['bypass']);

        $this->assertSame('finished', $this->installer()->tick());
        $this->assertSame(UpdateState::DONE, $this->state->status());
        $this->assertFalse($this->ops->down);
        $this->assertSame(['down', 'clear', 'migrate', 'health', 'rebuild', 'up'], $this->ops->calls);
        $this->assertSame([['done', self::OLD, self::NEW, null]], $this->ops->notified);

        $this->assertSame('SECRET=mine', $this->read('.env'), 'settings are never touched');
        $this->assertSame('member data', $this->read('storage/data.txt'));
        $this->assertFileDoesNotExist($this->site.'/storage/evil.txt');
        $this->assertFileExists($this->paths->backupPath(self::OLD));
        $this->assertFileDoesNotExist($this->paths->packagePath(self::NEW), 'the used package is cleaned');
        $this->assertNull($this->installer()->tick(), 'nothing left to do');
    }

    public function test_a_failing_migration_puts_the_old_release_back(): void
    {
        $this->release();
        $this->installer()->tick();
        $this->ops->failMigrate = true;

        $this->assertSame('rolled_back', $this->installer()->tick());

        $this->assertSame(UpdateState::ROLLED_BACK, $this->state->status());
        $this->assertSame('a v1', $this->read('app/a.php'));
        $this->assertSame('artisan v1', $this->read('artisan'));
        $this->assertSame('old file', $this->read('app/old.php'), 'a removed file comes back');
        $this->assertFileDoesNotExist($this->site.'/app/new.php', 'a file the release added goes away');
        $this->assertSame(self::OLD, $this->installer()->currentId());
        $this->assertFalse($this->ops->down);
        $this->assertSame('rolled_back', $this->ops->notified[0][0]);
        $this->assertStringContainsString('Migration failed', (string) $this->state->get()['error']);
    }

    public function test_a_release_that_does_not_start_is_rolled_back(): void
    {
        $this->release();
        $this->installer()->tick();
        $this->ops->healthProblem = 'module Bubbles failed';

        $this->assertSame('rolled_back', $this->installer()->tick());
        $this->assertSame('a v1', $this->read('app/a.php'));
    }

    public function test_a_tampered_package_is_refused_before_any_file_is_touched(): void
    {
        $this->release();
        file_put_contents($this->paths->packagePath(self::NEW), file_get_contents($this->paths->packagePath(self::NEW)).'tampered');

        $this->assertSame('failed', $this->installer()->tick());

        $this->assertSame(UpdateState::FAILED, $this->state->status());
        $this->assertSame('a v1', $this->read('app/a.php'));
        $this->assertSame(self::OLD, $this->installer()->currentId());
        $this->assertStringContainsString('signature', (string) $this->state->get()['error']);
        $this->assertNotContains('down', $this->ops->calls, 'the site was never closed');
    }

    public function test_a_package_signed_with_another_key_is_refused(): void
    {
        [$attackerPrivate] = ReleaseSignature::generateKeyPair(2048);
        $this->release(privateKey: $attackerPrivate);

        $this->assertSame('failed', $this->installer()->tick());
        $this->assertSame('a v1', $this->read('app/a.php'));
    }

    public function test_an_unsigned_package_or_a_missing_key_is_refused(): void
    {
        $this->release();
        unlink($this->paths->signaturePath(self::NEW));
        $this->assertSame('failed', $this->installer()->tick());

        $this->release();
        $this->assertSame('failed', $this->installer('')->tick(), 'without a public key nothing verifies');
        $this->assertSame('a v1', $this->read('app/a.php'));
    }

    public function test_the_type_and_id_cannot_be_changed_without_the_key(): void
    {
        $this->release(type: 'patch');
        $signature = json_decode((string) file_get_contents($this->paths->signaturePath(self::NEW)), true);
        $signature['type'] = 'minor'; // someone disguises a release as another type
        file_put_contents($this->paths->signaturePath(self::NEW), json_encode($signature));

        $this->assertSame('failed', $this->installer()->tick());
    }

    public function test_an_old_or_same_release_cannot_be_installed_again(): void
    {
        $this->release(self::OLD); // replay of a genuinely signed, older package

        $this->assertSame('failed', $this->installer()->tick());
        $this->assertStringContainsString('not newer', (string) $this->state->get()['error']);
    }

    public function test_a_development_copy_is_never_overwritten(): void
    {
        unlink($this->site.'/release.json');
        $this->release();

        $this->assertSame('failed', $this->installer()->tick());
        $this->assertSame('a v1', $this->read('app/a.php'));
    }

    public function test_hostile_archives_are_refused(): void
    {
        foreach (['../evil.php', 'app/../../evil.php', '/etc/passwd', 'C:/evil.php', 'app\\evil.php'] as $name) {
            $path = $this->dir.'/hostile.zip';
            is_file($path) && unlink($path);
            $zip = new ZipArchive;
            $zip->open($path, ZipArchive::CREATE);
            $zip->addFromString('release.json', json_encode(['id' => self::NEW, 'type' => 'minor']));
            $zip->addFromString($name, 'x');
            $zip->close();

            try {
                ReleaseArchive::open($path);
                $this->fail("{$name} should be refused");
            } catch (UpdateRefused $e) {
                $this->assertStringContainsString('Unsafe path', $e->getMessage());
            }
        }

        $path = $this->dir.'/no-manifest.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('app/a.php', 'x');
        $zip->close();
        $this->expectException(UpdateRefused::class);
        ReleaseArchive::open($path);
    }

    public function test_a_run_that_died_half_way_is_recovered_at_the_next_tick(): void
    {
        $this->release();
        $this->installer()->tick(); // files written, "applied"
        $this->state->change(fn (array $s) => [...$s, 'status' => UpdateState::FINISHING]); // the second step died

        $this->assertSame('rolled_back', $this->installer()->tick());

        $this->assertSame('a v1', $this->read('app/a.php'));
        $this->assertFalse($this->ops->down);
        $this->assertSame(self::OLD, $this->installer()->currentId());
    }

    public function test_a_finished_update_can_be_rolled_back_by_hand(): void
    {
        $this->release();
        $this->installer()->tick();
        $this->installer()->tick();
        $this->assertSame('a v2', $this->read('app/a.php'));

        $this->queue(self::OLD, command: 'rollback');
        $this->assertSame('rolled_back', $this->installer()->tick());

        $this->assertSame('a v1', $this->read('app/a.php'));
        $this->assertSame('old file', $this->read('app/old.php'));
        $this->assertFileDoesNotExist($this->site.'/app/new.php');
        $this->assertSame(self::OLD, $this->installer()->currentId());
        $this->assertSame('SECRET=mine', $this->read('.env'));
        $this->assertFalse($this->ops->down);
    }

    public function test_a_rollback_without_backup_fails_cleanly(): void
    {
        $this->queue(self::OLD, command: 'rollback');

        $this->assertSame('failed', $this->installer()->tick());
        $this->assertStringContainsString('no backup', (string) $this->state->get()['error']);
    }

    public function test_a_site_already_in_maintenance_stays_in_maintenance(): void
    {
        $this->ops->down = true;
        $this->release();
        $this->installer()->tick();
        $this->installer()->tick();

        $this->assertTrue($this->ops->down, 'the administrator had closed the site: the update does not reopen it');
        $this->assertNotContains('up', $this->ops->calls);
    }

    public function test_only_two_backups_are_kept(): void
    {
        $previous = self::OLD;
        foreach (['2026.03.01.0100', '2026.04.01.0100', '2026.05.01.0100'] as $i => $id) {
            $this->release($id);
            $this->installer()->tick();
            // the backup of the release just replaced gets a distinct age, so "the two newest" is well defined
            touch($this->paths->backupPath($previous), time() + $i * 10);
            $this->installer()->tick();
            $previous = $id;
        }

        $this->assertCount(2, glob($this->paths->backups().'/xiahdeh-*.zip'));
        $this->assertFileExists($this->paths->backupPath('2026.04.01.0100'));
        $this->assertFileDoesNotExist($this->paths->backupPath(self::OLD), 'the oldest backup is dropped');
    }

    private function remove(string $path): void
    {
        if (! is_dir($path)) {
            @unlink($path);

            return;
        }
        foreach (scandir($path) ?: [] as $item) {
            if ($item !== '.' && $item !== '..') {
                $this->remove($path.DIRECTORY_SEPARATOR.$item);
            }
        }
        @rmdir($path);
    }
}
