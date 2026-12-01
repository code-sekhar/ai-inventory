<?php

namespace App;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

class InventoryDecimal
{
    public static function of(string|int $value): BigDecimal
    {
        return BigDecimal::of($value);
    }

    public static function quantity(string|int $value): string
    {
        return (string) self::of($value)->toScale(6);
    }

    public static function value(string|int $value): string
    {
        return (string) self::of($value)->toScale(8, RoundingMode::HALF_UP);
    }

    public static function money(string|int $value): string
    {
        return (string) self::of($value)->toScale(2, RoundingMode::HALF_UP);
    }

    public static function average(string $value, string $quantity): string
    {
        return self::of($quantity)->isZero() ? '0.000000000000' : (string) self::of($value)->dividedBy($quantity, 12, RoundingMode::HALF_UP);
    }

    public static function issueValue(string $value, string $quantity, string $issued): string
    {
        return self::of($quantity)->isEqualTo($issued) ? self::value($value) : (string) self::of($value)->multipliedBy($issued)->dividedBy($quantity, 8, RoundingMode::HALF_UP);
    }

    public static function bounds(string $quantity, string $value): void
    {
        if (self::of($quantity)->isNegative() || self::of($value)->isNegative() || self::of($quantity)->isGreaterThan('999999999999999999.999999') || self::of($value)->isGreaterThan('999999999999999999999999999999.99999999')) {
            throw ValidationException::withMessages(['lines' => 'The resulting stock is outside the supported quantity or value limits.']);
        }
    }
}
