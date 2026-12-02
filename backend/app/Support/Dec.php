<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Helpers de aritmética decimal (brick/math). Nunca usar float para dinero ni cantidades.
 */
final class Dec
{
    /** Escala usada en divisiones intermedias. */
    public const SCALE = 10;

    public static function of(mixed $value): BigDecimal
    {
        if ($value instanceof BigDecimal) {
            return $value;
        }
        if ($value instanceof BigNumber) {
            return $value->toBigDecimal();
        }
        if ($value === null || $value === '') {
            return BigDecimal::zero();
        }
        if (is_bool($value)) {
            return BigDecimal::of($value ? 1 : 0);
        }
        if (is_int($value)) {
            return BigDecimal::of($value);
        }
        if (is_float($value)) {
            // Literales de fórmulas / JSON: se convierten por su representación corta (precision 14).
            return BigDecimal::of(self::floatToString($value));
        }
        if (is_string($value)) {
            $normalized = self::normalizeString($value);
            if ($normalized === null) {
                throw new InvalidArgumentException("Valor numérico inválido: {$value}");
            }

            return BigDecimal::of($normalized);
        }

        throw new InvalidArgumentException('Valor numérico inválido.');
    }

    /** Acepta "2,60", "2.60", "1.234,56" y "1234.56". Devuelve null si no es un número. */
    public static function normalizeString(string $value): ?string
    {
        $s = str_replace([' ', "\u{00A0}"], '', trim($value));
        if ($s === '') {
            return null;
        }
        if (str_contains($s, ',') && str_contains($s, '.')) {
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        } elseif (str_contains($s, ',')) {
            $s = str_replace(',', '.', $s);
        }
        if (! preg_match('/^-?\d+(\.\d+)?$/', $s) && ! preg_match('/^-?\.\d+$/', $s)) {
            return null;
        }

        return $s;
    }

    public static function isNumeric(mixed $value): bool
    {
        if (is_int($value) || is_float($value) || $value instanceof BigNumber) {
            return true;
        }

        return is_string($value) && self::normalizeString($value) !== null;
    }

    public static function money(mixed $value): BigDecimal
    {
        return self::of($value)->toScale(2, RoundingMode::HALF_UP);
    }

    public static function qty(mixed $value): BigDecimal
    {
        return self::of($value)->toScale(4, RoundingMode::HALF_UP);
    }

    public static function div(mixed $a, mixed $b): BigDecimal
    {
        return self::of($a)->dividedBy(self::of($b), self::SCALE, RoundingMode::HALF_UP);
    }

    public static function pct(mixed $amount, mixed $pct): BigDecimal
    {
        return self::div(self::of($amount)->multipliedBy(self::of($pct)), 100);
    }

    public static function ceil(mixed $value): BigDecimal
    {
        return self::of($value)->toScale(0, RoundingMode::CEILING);
    }

    /** Representación canónica sin ceros de más ("162.5", "2", "0.0833"). */
    public static function plain(mixed $value, int $maxScale = 4): string
    {
        $d = self::of($value)->toScale($maxScale, RoundingMode::HALF_UP)->stripTrailingZeros();

        return (string) $d;
    }

    /** Formato argentino para textos: "1.234,5" (sin ceros de más). */
    public static function fmt(mixed $value, int $maxDecimals = 2): string
    {
        $d = self::of($value)->toScale($maxDecimals, RoundingMode::HALF_UP)->stripTrailingZeros();
        $s = (string) $d;
        $negative = str_starts_with($s, '-');
        $s = ltrim($s, '-');
        [$int, $frac] = array_pad(explode('.', $s, 2), 2, '');
        $int = strrev(implode('.', str_split(strrev($int), 3)));

        return ($negative ? '-' : '').$int.($frac !== '' ? ','.$frac : '');
    }

    /** Formato de moneda argentino: "$ 1.234,56". */
    public static function ars(mixed $value): string
    {
        $d = self::money($value);
        $s = (string) $d;
        $negative = str_starts_with($s, '-');
        [$int, $frac] = explode('.', ltrim($s, '-'));
        $int = strrev(implode('.', str_split(strrev($int), 3)));

        return ($negative ? '-' : '').'$ '.$int.','.$frac;
    }

    private static function floatToString(float $value): string
    {
        $s = sprintf('%.14G', $value);
        if (str_contains($s, 'E')) {
            $s = number_format($value, 10, '.', '');
        }

        return $s;
    }
}
