<?php

namespace App\Validation;

/**
 * Validation rules the Laravel version had built in and CodeIgniter lacks.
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
