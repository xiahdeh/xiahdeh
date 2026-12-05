<?php

namespace Modules\Core\Tests;

use Modules\Core\Support\Format;
use Tests\TestCase;

class FormatTest extends TestCase
{
    public function test_moments_are_shown_in_paris_time_whatever_the_server_clock(): void
    {
        // Midnight in Paris (winter, UTC+1) is 23:00 UTC the day before: it must still read 00:00.
        $this->assertSame('2026-12-05 00:00', Format::moment(strtotime('2026-12-04 23:00:00 UTC') * 1000)->format('Y-m-d H:i'));
        $this->assertSame('2026-07-05 00:00', Format::at(strtotime('2026-07-04 22:00:00 UTC'))->format('Y-m-d H:i'), 'and in summer (UTC+2)');
    }
}
