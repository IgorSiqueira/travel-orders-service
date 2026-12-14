<?php

namespace App\Http\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Data e hora no formato ISO 8601 com fuso horário obrigatório, como `2027-01-15T09:30:00-03:00`
 * ou `2027-01-15T12:30:00Z`. Sem o fuso não há como saber a que instante o horário se refere.
 */
final class Iso8601DateTimeWithTimezone implements ValidationRule
{
    private const PATTERN = '/^(?<year>\d{4})-(?<month>\d{2})-(?<day>\d{2})'
        .'T(?<hour>\d{2}):(?<minute>\d{2})(?::(?<second>\d{2})(?:\.\d{1,6})?)?'
        .'(?:Z|[+-](?<offsetHour>\d{2}):?(?<offsetMinute>\d{2}))$/';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isValid($value)) {
            $fail('validation.iso8601_with_timezone')->translate();
        }
    }

    private static function isValid(string $value): bool
    {
        if (preg_match(self::PATTERN, $value, $parts) !== 1) {
            return false;
        }

        return checkdate((int) $parts['month'], (int) $parts['day'], (int) $parts['year'])
            && (int) $parts['hour'] <= 23
            && (int) $parts['minute'] <= 59
            && (int) ($parts['second'] ?? 0) <= 59
            && (int) ($parts['offsetHour'] ?? 0) <= 14
            && (int) ($parts['offsetMinute'] ?? 0) <= 59;
    }
}
