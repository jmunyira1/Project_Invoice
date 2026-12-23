<?php

namespace App\Libraries;

use DateTimeImmutable;

/**
 * How often something comes back, and when next.
 */
class RepeatPeriod
{
    public const LABELS = [
        'month'     => 'Every month',
        'quarter'   => 'Every 3 months',
        'half_year' => 'Every 6 months',
        'year'      => 'Every year',
    ];
    public const MONTHS = [
        'month'     => 1,
        'quarter'   => 3,
        'half_year' => 6,
        'year'      => 12,
    ];

    /**
     * The date one period later. $anchorDay is the day of the month it started
     * on, so that the 31st stays the end of the month: 31 Jan, 28 Feb, 31 Mar.
     */
    public static function next(string $date, string $period, int $anchorDay): string
    {
        $month = new DateTimeImmutable(substr($date, 0, 7) . '-01 +' . self::MONTHS[$period] . ' months');

        return $month->format('Y-m-') . sprintf('%02d', min($anchorDay, (int) $month->format('t')));
    }

    /**
     * The last day that a period starting on $date covers.
     */
    public static function end(string $date, string $period, int $anchorDay): string
    {
        return (new DateTimeImmutable(self::next($date, $period, $anchorDay) . ' -1 day'))->format('Y-m-d');
    }
}
