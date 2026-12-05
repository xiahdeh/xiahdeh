<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Tests never touch the real files of the local demo (photos, documents, attachments): a test that deletes
        // "Bubble 1" must not delete the photos of the demo's Bubble 1.
        foreach (array_unique(['local', 'public', (string) config('xiahdeh.files_disk')]) as $disk) {
            Storage::fake($disk);
        }
    }
}
