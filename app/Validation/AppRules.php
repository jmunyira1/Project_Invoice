<?php

namespace App\Validation;

use CodeIgniter\I18n\Time;

/**
 * Validation rules that CodeIgniter lacks.
 */
class AppRules
{
    /**
     * The field (a date) is on or after another date field in the same request.
     * Usage: date_on_or_after[issue_date]. Passes when either side is empty.
     *
     * @param array<string, mixed> $data
     */
    public function date_on_or_after(?string $value, string $otherField, array $data): bool
    {
        $other = $data[$otherField] ?? null;

        if ($value === null || $value === '' || $other === null || $other === '') {
            return true;
        }

        $a = strtotime($value);
        $b = strtotime((string) $other);

        return $a !== false && $b !== false && $a >= $b;
    }

    /**
     * A date (2026-12-23) with a year that can be right. When someone types
     * the year as "26", browsers send 0026-12-23.
     */
    public function sensible_date(mixed $value): bool
    {
        return is_sensible_date($value);
    }

    /**
     * For money that came in or went out.
     */
    public function not_in_future(mixed $value): bool
    {
        return (string) $value <= Time::today()->toDateString();
    }

    /**
     * For what comes back every month: with 2006 instead of 2026 it would be
     * added for twenty years.
     */
    public function not_over_a_year_ago(mixed $value): bool
    {
        return (string) $value >= Time::today()->subYears(1)->toDateString();
    }

    /**
     * A checkbox-style boolean: empty, 0/1, true/false, on/off, yes/no.
     */
    public function boolish(mixed $value): bool
    {
        if ($value === null || $value === '' || is_bool($value)) {
            return true;
        }

        return in_array(strtolower((string) $value), ['0', '1', 'true', 'false', 'on', 'off', 'yes', 'no'], true);
    }
}
