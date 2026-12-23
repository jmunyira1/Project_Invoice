<?php

namespace App\Libraries;

/**
 * Sums that must come out right to the cent.
 */
class Money
{
    /**
     * Split an amount in the proportions of others. The parts add up to
     * exactly the amount.
     *
     * @param array<array-key, float> $parts
     *
     * @return array<array-key, float> empty when there is nothing to go by
     */
    public static function split(float $amount, array $parts): array
    {
        $total = array_sum($parts);

        if ($total <= 0) {
            return [];
        }

        $left = $amount;
        $last = array_key_last($parts);

        foreach ($parts as $key => $part) {
            $parts[$key] = $key === $last ? round($left, 2) : round($amount * $part / $total, 2);
            $left -= $parts[$key];
        }

        return $parts;
    }
}
