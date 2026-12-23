<?php

namespace App\Libraries;

/**
 * The scale of a chart: round steps from zero to (at least) the highest value.
 */
final class ChartScale
{
    /**
     * @var list<float> the steps, from zero up
     */
    public readonly array $ticks;

    private readonly float $top;

    public function __construct(float $highest)
    {
        $rough = max($highest, 1) / 4;
        $power = 10 ** floor(log10($rough));
        $step  = 10 * $power;

        foreach ([1, 2, 2.5, 5] as $factor) {
            if ($factor * $power >= $rough) {
                $step = $factor * $power;
                break;
            }
        }

        $steps       = (int) max(1, ceil(round($highest / $step, 6)));
        $this->ticks = array_map(static fn (int $i): float => $i * $step, range(0, $steps));
        $this->top   = $steps * $step;
    }

    /**
     * How high a value is, as a percentage of the scale. Below zero has no
     * height.
     */
    public function height(float $value): float
    {
        return round(max(0.0, min(100.0, $value / $this->top * 100)), 2);
    }

    /**
     * "2,500", or short on a scale that goes higher: "25K", "1.5M".
     */
    public function label(float $tick): string
    {
        return match (true) {
            $tick == 0             => '0',
            $this->top >= 1000000 => plain_number($tick / 1000000) . 'M',
            $this->top >= 10000   => plain_number($tick / 1000) . 'K',
            default                => plain_number($tick),
        };
    }
}
