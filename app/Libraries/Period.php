<?php

namespace App\Libraries;

use CodeIgniter\I18n\Time;
use DateTimeImmutable;

/**
 * The dates a report is about, chosen in the query string:
 * ?period=last_month or ?period=custom&from=2026-12-01&to=2026-12-15
 */
final class Period
{
    public const CHOICES = [
        'this_month'   => 'This month',
        'last_month'   => 'Last month',
        'this_quarter' => 'This quarter',
        'last_quarter' => 'Last quarter',
        'this_year'    => 'This year',
        'last_year'    => 'Last year',
        'custom'       => 'Other dates',
    ];

    public function __construct(
        public readonly string $from,
        public readonly string $to,
        public readonly string $choice = 'custom',
    ) {
    }

    public static function fromRequest(string $default = 'this_month'): self
    {
        $request = service('request');
        $choice  = (string) $request->getGet('period');
        $from    = $request->getGet('from');
        $to      = $request->getGet('to');

        if ($choice === 'custom' && is_sensible_date($from) && is_sensible_date($to)) {
            return $from <= $to ? new self($from, $to) : new self($to, $from);
        }

        return self::named(isset(self::CHOICES[$choice]) && $choice !== 'custom' ? $choice : $default);
    }

    public static function named(string $choice): self
    {
        $today   = new DateTimeImmutable(Time::today()->toDateString());
        $quarter = $today->setDate((int) $today->format('Y'), intdiv((int) $today->format('n') - 1, 3) * 3 + 1, 1);

        [$from, $months] = match ($choice) {
            'last_month'   => [$today->modify('first day of last month'), 1],
            'this_quarter' => [$quarter, 3],
            'last_quarter' => [$quarter->modify('-3 months'), 3],
            'this_year'    => [$today->modify('first day of January this year'), 12],
            'last_year'    => [$today->modify('first day of January last year'), 12],
            default        => [$today->modify('first day of this month'), 1],
        };

        return new self($from->format('Y-m-d'), $from->modify("+{$months} months -1 day")->format('Y-m-d'), $choice);
    }

    public function label(): string
    {
        $from = new DateTimeImmutable($this->from);
        $to   = new DateTimeImmutable($this->to);

        if ($from->format('d') === '01' && $this->to === $from->format('Y-m-t')) {
            return $from->format('F Y');
        }
        if ($from->format('m-d') === '01-01' && $this->to === $from->format('Y') . '-12-31') {
            return $from->format('Y');
        }

        return $from->format($from->format('Y') === $to->format('Y') ? 'j M' : 'j M Y') . ' – ' . $to->format('j M Y');
    }

    /**
     * The period just before this one, to compare with: for whole months the
     * same number of months, otherwise the same number of days.
     */
    public function previous(): self
    {
        $from = new DateTimeImmutable($this->from);
        $end  = (new DateTimeImmutable($this->to))->modify('+1 day');

        if ($from->format('d') === '01' && $end->format('d') === '01') {
            $months = ((int) $end->format('Y') - (int) $from->format('Y')) * 12 + (int) $end->format('n') - (int) $from->format('n');
            $start  = $from->modify("-{$months} months");
        } else {
            $start = $from->modify('-' . $from->diff($end)->days . ' days');
        }

        return new self($start->format('Y-m-d'), $from->modify('-1 day')->format('Y-m-d'));
    }

    /**
     * The months it covers, as 'Y-m'.
     *
     * @return list<string>
     */
    public function months(): array
    {
        $months = [];

        for ($month = new DateTimeImmutable(substr($this->from, 0, 7) . '-01'); $month->format('Y-m-d') <= $this->to; $month = $month->modify('+1 month')) {
            $months[] = $month->format('Y-m');
        }

        return $months;
    }

    /**
     * This choice for the query string of a link.
     *
     * @return array<string, string>
     */
    public function query(): array
    {
        return $this->choice === 'custom'
            ? ['period' => 'custom', 'from' => $this->from, 'to' => $this->to]
            : ['period' => $this->choice];
    }
}
