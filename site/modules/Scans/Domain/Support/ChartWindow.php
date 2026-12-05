<?php

namespace Modules\Scans\Domain\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Modules\Core\Support\Format;

/**
 * The slice of an address's history the progress chart shows: the last week / month / 3 / 6 / 9 months / year counted back from today
 * (the arrows move it one period into the past or back), or two dates picked by hand. The analysis being looked at is always kept in
 * the chart, whatever its age. Everything is counted in the display time zone (Paris).
 */
final class ChartWindow
{
    public const DEFAULT = '1m';

    /** Length of each period: weeks or months. */
    public const RANGES = ['1w' => ['weeks', 1], '1m' => ['months', 1], '3m' => ['months', 3], '6m' => ['months', 6], '9m' => ['months', 9], '1y' => ['months', 12]];

    public const CUSTOM = 'custom';

    public static function range(string $range): string
    {
        return $range === self::CUSTOM || isset(self::RANGES[$range]) ? $range : self::DEFAULT;
    }

    /**
     * @param  list<array<string, mixed>>  $history  the engine's history of the address (finishedAt in milliseconds)
     * @param  int  $shift  how many periods back (0 = ending today)
     * @return array{points: list<array<string, mixed>>, from: CarbonImmutable, to: CarbonImmutable, older: bool, newer: bool, custom: bool, range: string, picking: bool, invalid: bool} custom = two usable dates are
     *                                                                                                                                                                                    set; picking = the custom period is chosen (so the date fields show); invalid = dates given but start after end
     */
    public static function apply(array $history, string $range, int $shift, string $from, string $to, ?string $currentKey, ?CarbonInterface $now = null): array
    {
        $today = CarbonImmutable::instance($now ?? now())->setTimezone(Format::TIMEZONE)->endOfDay();
        $custom = self::dates($range, $from, $to);

        if ($custom !== null) {
            [$start, $end] = $custom;
        } else {
            [$unit, $count] = self::RANGES[self::range($range)] ?? self::RANGES[self::DEFAULT];
            $shift = max(0, $shift);
            $end = self::back($today, $unit, $count * $shift);
            $start = self::back($end, $unit, $count)->addSecond();
        }

        $points = [];
        $older = false;
        $newer = false;
        foreach ($history as $point) {
            $at = Format::moment((int) ($point['finishedAt'] ?? 0));
            if ($at < $start) {
                $older = true;
            } elseif ($at > $end) {
                $newer = true;
            }
            if (($at >= $start && $at <= $end) || (SeriesLink::key($point) === $currentKey && $currentKey !== null)) {
                $points[] = $point;
            }
        }

        return [
            'points' => $points, 'from' => $start, 'to' => $end, 'older' => $older, 'newer' => $newer,
            'custom' => $custom !== null,
            'range' => self::range($range),
            'picking' => $range === self::CUSTOM,
            'invalid' => $range === self::CUSTOM && $custom === null && $from !== '' && $to !== '',
        ];
    }

    /** What a custom period starts with: the last month, as two `Y-m-d` dates. */
    public static function defaultDates(?CarbonInterface $now = null): array
    {
        $today = CarbonImmutable::instance($now ?? now())->setTimezone(Format::TIMEZONE)->startOfDay();

        return [self::back($today, 'months', 1)->format('Y-m-d'), $today->format('Y-m-d')];
    }

    /** A custom period moved one length of itself into the past (direction 1) or toward today (-1), never past today. Unusable dates are returned as they are. */
    public static function shiftDates(string $from, string $to, int $direction, ?CarbonInterface $now = null): array
    {
        $dates = self::dates(self::CUSTOM, $from, $to);
        if ($dates === null) {
            return [$from, $to];
        }
        $today = CarbonImmutable::instance($now ?? now())->setTimezone(Format::TIMEZONE)->startOfDay();
        $days = (int) round($dates[0]->startOfDay()->diffInDays($dates[1]->startOfDay())) + 1;
        $step = $days * ($direction <=> 0);
        $start = $dates[0]->startOfDay()->subDays($step);
        $end = $dates[1]->startOfDay()->subDays($step);
        if ($end > $today) {
            $end = $today;
            $start = $today->subDays($days - 1);
        }

        return [$start->format('Y-m-d'), $end->format('Y-m-d')];
    }

    /** The two dates of a custom range, start of the first day and end of the last, or null when the range is not custom or the dates are not usable. */
    private static function dates(string $range, string $from, string $to): ?array
    {
        if ($range !== self::CUSTOM) {
            return null;
        }
        $parse = fn (string $date) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $date, Format::TIMEZONE) : false;
        $start = $parse($from);
        $end = $parse($to);

        return $start && $end && $start <= $end ? [$start->startOfDay(), $end->endOfDay()] : null;
    }

    private static function back(CarbonImmutable $date, string $unit, int $count): CarbonImmutable
    {
        return $unit === 'weeks' ? $date->subWeeks($count) : $date->subMonthsNoOverflow($count);
    }
}
