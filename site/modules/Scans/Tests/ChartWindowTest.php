<?php

namespace Modules\Scans\Tests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Modules\Accounts\Domain\Factories\UserFactory;
use Modules\Scans\Domain\Support\ChartWindow;
use Modules\Scans\Http\Livewire\ScanShow;
use Tests\TestCase;

class ChartWindowTest extends TestCase
{
    use RefreshDatabase;

    private const ID = '0123456789abcdef0123456789abcdef';

    /** One point per given date (Paris time, noon). */
    private function history(string ...$dates): array
    {
        return array_map(fn (string $date, int $i) => ['id' => str_pad((string) ($i + 1), 32, 'a'), 'finishedAt' => CarbonImmutable::parse($date.' 12:00', 'Europe/Paris')->getTimestampMs(), 'scores' => ['quality' => 70]], $dates, array_keys($dates));
    }

    private function now(): CarbonImmutable
    {
        return CarbonImmutable::parse('2026-12-05 10:00', 'Europe/Paris');
    }

    /** @return list<string> the ids kept */
    private function ids(array $window): array
    {
        return array_column($window['points'], 'id');
    }

    public function test_the_default_period_is_the_last_month_and_the_current_analysis_is_always_kept(): void
    {
        $history = $this->history('2026-09-01', '2026-11-10', '2026-12-04');
        $window = ChartWindow::apply($history, '1m', 0, '', '', null, $this->now());

        $this->assertSame([$history[1]['id'], $history[2]['id']], $this->ids($window));
        $this->assertTrue($window['older']);
        $this->assertFalse($window['newer']);

        $this->assertSame($history[0]['id'], $this->ids(ChartWindow::apply($history, '1m', 0, '', '', $history[0]['id'], $this->now()))[0], 'the analysis being looked at stays, whatever its age');
    }

    public function test_the_arrows_move_the_period_back_by_one_period(): void
    {
        $history = $this->history('2026-09-20', '2026-10-20', '2026-12-04');

        $back = ChartWindow::apply($history, '1m', 1, '', '', null, $this->now());
        $this->assertSame([$history[1]['id']], $this->ids($back));
        $this->assertTrue($back['older'] && $back['newer']);

        $this->assertSame([$history[0]['id']], $this->ids(ChartWindow::apply($history, '1m', 2, '', '', null, $this->now())));
        $this->assertSame([$history[0]['id'], $history[1]['id'], $history[2]['id']], $this->ids(ChartWindow::apply($history, '3m', 0, '', '', null, $this->now())));
        $this->assertSame([$history[2]['id']], $this->ids(ChartWindow::apply($history, '1w', 0, '', '', null, $this->now())));
    }

    public function test_a_custom_period_takes_two_dates_and_a_bad_one_falls_back_to_the_month(): void
    {
        $history = $this->history('2026-09-20', '2026-11-10', '2026-12-04');

        $custom = ChartWindow::apply($history, 'custom', 0, '2026-09-01', '2026-11-10', null, $this->now());
        $this->assertSame([$history[0]['id'], $history[1]['id']], $this->ids($custom));
        $this->assertTrue($custom['custom'] && $custom['newer']);

        foreach ([['2026-11-10', '2026-09-01'], ['nope', '2026-11-10'], ['', '']] as [$from, $to]) {
            $window = ChartWindow::apply($history, 'custom', 0, $from, $to, null, $this->now());
            $this->assertFalse($window['custom']);
            $this->assertSame([$history[1]['id'], $history[2]['id']], $this->ids($window));
        }
        $this->assertSame('1m', ChartWindow::range('forever'));
    }

    public function test_the_page_keeps_the_period_and_the_arrows_stay_inside_the_history(): void
    {
        $owner = UserFactory::new()->create();
        $now = CarbonImmutable::parse('2026-12-05 10:00', 'Europe/Paris');
        $this->travelTo($now);
        $history = $this->history('2026-09-20', '2026-11-10', '2026-12-04');
        $history[2]['id'] = self::ID;
        Http::fake(['engine.test/v1/scans/*' => Http::response(['scan' => ['id' => self::ID, 'url' => 'https://example.com/', 'host' => 'example.com', 'status' => 'done', 'owner' => (string) $owner->id, 'progress' => 100, 'createdAt' => 1_795_000_000_000, 'scores' => ['quality' => 70]], 'report' => [], 'history' => $history])]);

        Livewire::actingAs($owner)->test(ScanShow::class, ['id' => self::ID])
            ->assertSet('range', '1m')->assertSet('shift', 0)
            ->call('shiftChart', -1)->assertSet('shift', 0)          // already today: no going forward
            ->call('shiftChart', 1)->assertSet('shift', 1)
            ->set('range', '3m')->assertSet('shift', 0)               // a new period starts from today again
            ->set('range', 'forever')->assertSet('range', '1m')
            ->set('range', 'custom')->set('from', '2026-09-01')->set('to', '2026-09-30')->assertSee('chart-from', false);
    }
}
