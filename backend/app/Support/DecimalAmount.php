<?php

namespace App\Support;

use InvalidArgumentException;

final class DecimalAmount
{
    /**
     * Calculate quantity × unit price × (1 - discount / 100), rounded
     * half-up to four decimal places without binary floating-point math.
     */
    public static function lineTotal(string|int|float $quantity, string|int|float $unitPrice, string|int|float $discountRate = '0'): string
    {
        $quantityScaled = self::scaledInteger((string) $quantity, 6);
        $priceScaled = self::scaledInteger((string) $unitPrice, 4);
        $discountScaled = self::scaledInteger((string) $discountRate, 4);

        if (self::compare($discountScaled, '1000000') > 0) {
            throw new InvalidArgumentException('Discount rate cannot exceed 100 percent.');
        }

        $discountFactor = (string) (1000000 - (int) $discountScaled);
        $product = self::multiply(self::multiply($quantityScaled, $priceScaled), $discountFactor);

        // qty(6) × price(4) × discount factor(6); result is stored at scale 4.
        $rounded = self::dividePowerOfTenRounded($product, 12);

        return self::formatScaled($rounded, 4);
    }

    /**
     * Convert a scale-4 amount using a scale-8 rate; result is rounded half-up to scale 4.
     */
    public static function convertAmount(string|int|float $amount, string|int|float $rate): string
    {
        $amountScaled = self::scaledInteger((string) $amount, 4);
        $rateScaled = self::scaledInteger((string) $rate, 8);
        $product = self::multiply($amountScaled, $rateScaled);

        return self::formatScaled(self::dividePowerOfTenRounded($product, 8), 4);
    }

    /** Add non-negative quantities represented at scale 6. */
    public static function addQuantities(string|int|float $left, string|int|float $right): string
    {
        $a = self::scaledInteger((string) $left, 6);
        $b = self::scaledInteger((string) $right, 6);
        return self::formatScaled(self::addIntegers($a, $b), 6);
    }

    /** Add non-negative decimal amounts represented at scale 4. */
    public static function add(string $left, string $right): string
    {
        $a = self::scaledInteger($left, 4);
        $b = self::scaledInteger($right, 4);
        return self::formatScaled(self::addIntegers($a, $b), 4);
    }

    public static function subtractAmounts(string|int|float $left, string|int|float $right): string
    {
        $a = self::scaledInteger((string) $left, 4);
        $b = self::scaledInteger((string) $right, 4);
        if (self::compare($a, $b) < 0) {
            throw new InvalidArgumentException('Amount subtraction cannot produce a negative result.');
        }
        return self::formatScaled(self::subtractIntegers($a, $b), 4);
    }

    public static function compareAmounts(string|int|float $left, string|int|float $right): int
    {
        return self::compare(self::scaledInteger((string) $left, 4), self::scaledInteger((string) $right, 4));
    }

    public static function compareQuantities(string|int|float $left, string|int|float $right): int
    {
        return self::compare(self::scaledInteger((string) $left, 6), self::scaledInteger((string) $right, 6));
    }

    public static function subtractQuantities(string|int|float $left, string|int|float $right): string
    {
        $a = self::scaledInteger((string) $left, 6);
        $b = self::scaledInteger((string) $right, 6);
        if (self::compare($a, $b) < 0) {
            throw new InvalidArgumentException('Quantity subtraction cannot produce a negative result.');
        }
        return self::formatScaled(self::subtractIntegers($a, $b), 6);
    }

    /**
     * Calculate a percentage tax from an exclusive taxable base.
     * Amounts use scale 4 and percentage rates use scale 6; rounding is half-up to scale 4.
     */
    public static function percentageAmount(string|int|float $amount, string|int|float $rate): string
    {
        $amountScaled = self::scaledInteger((string) $amount, 4);
        $rateScaled = self::scaledInteger((string) $rate, 6);
        if (self::compare($rateScaled, '100000000') > 0) {
            throw new InvalidArgumentException('Tax rate cannot exceed 100 percent.');
        }

        $product = self::multiply($amountScaled, $rateScaled);
        return self::formatScaled(self::divideRounded($product, '100000000'), 4);
    }

    /**
     * Extract the tax component from a tax-inclusive gross amount.
     * The taxable base is rounded half-up to scale 4; tax is gross minus that base.
     */
    public static function inclusiveTaxAmount(string|int|float $grossAmount, string|int|float $rate): string
    {
        $grossScaled = self::scaledInteger((string) $grossAmount, 4);
        $rateScaled = self::scaledInteger((string) $rate, 6);
        if (self::compare($rateScaled, '100000000') > 0) {
            throw new InvalidArgumentException('Tax rate cannot exceed 100 percent.');
        }

        $baseNumerator = self::multiply($grossScaled, '100000000');
        $baseDenominator = self::addIntegers('100000000', $rateScaled);
        $baseScaled = self::divideRounded($baseNumerator, $baseDenominator);

        return self::formatScaled(self::subtractIntegers($grossScaled, $baseScaled), 4);
    }

    private static function divideRounded(string $numerator, string $denominator): string
    {
        if ($denominator === '0') {
            throw new InvalidArgumentException('Division by zero.');
        }

        $quotient = '0';
        $remainder = '0';
        foreach (str_split(self::normalizeInteger($numerator)) as $digit) {
            $remainder = self::normalizeInteger(($remainder === '0' ? '' : $remainder) . $digit);
            $quotient = self::normalizeInteger($quotient . '0');
            while (self::compare($remainder, $denominator) >= 0) {
                $remainder = self::subtractIntegers($remainder, $denominator);
                $quotient = self::addIntegers($quotient, '1');
            }
        }

        if (self::compare(self::multiply($remainder, '2'), $denominator) >= 0) {
            $quotient = self::addIntegers($quotient, '1');
        }

        return $quotient;
    }

    private static function subtractIntegers(string $left, string $right): string
    {
        $i = strlen($left) - 1;
        $j = strlen($right) - 1;
        $borrow = 0;
        $result = '';
        while ($i >= 0) {
            $digit = (int) $left[$i--] - $borrow - ($j >= 0 ? (int) $right[$j--] : 0);
            $borrow = $digit < 0 ? 1 : 0;
            $result = (($digit + ($borrow * 10)) % 10) . $result;
        }
        return self::normalizeInteger($result);
    }

    private static function scaledInteger(string $value, int $scale): string
    {
        $value = trim($value);
        if (!preg_match('/^\\+?\\d+(?:\\.\\d{1,' . $scale . '})?$/', $value)) {
            throw new InvalidArgumentException('Invalid decimal value.');
        }

        $value = ltrim($value, '+');
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return self::normalizeInteger($whole . str_pad($fraction, $scale, '0'));
    }

    private static function normalizeInteger(string $value): string
    {
        $value = ltrim($value, '0');
        return $value === '' ? '0' : $value;
    }

    private static function compare(string $left, string $right): int
    {
        $left = self::normalizeInteger($left);
        $right = self::normalizeInteger($right);
        return strlen($left) <=> strlen($right) ?: strcmp($left, $right);
    }

    private static function addIntegers(string $left, string $right): string
    {
        $i = strlen($left) - 1;
        $j = strlen($right) - 1;
        $carry = 0;
        $result = '';
        while ($i >= 0 || $j >= 0 || $carry > 0) {
            $sum = ($i >= 0 ? (int) $left[$i--] : 0)
                + ($j >= 0 ? (int) $right[$j--] : 0) + $carry;
            $result = ($sum % 10) . $result;
            $carry = intdiv($sum, 10);
        }
        return self::normalizeInteger($result);
    }

    private static function multiply(string $left, string $right): string
    {
        if ($left === '0' || $right === '0') {
            return '0';
        }
        $a = array_reverse(array_map('intval', str_split($left)));
        $b = array_reverse(array_map('intval', str_split($right)));
        $digits = array_fill(0, count($a) + count($b), 0);

        foreach ($a as $i => $digitA) {
            foreach ($b as $j => $digitB) {
                $digits[$i + $j] += $digitA * $digitB;
            }
        }
        for ($i = 0, $length = count($digits) - 1; $i < $length; $i++) {
            $digits[$i + 1] += intdiv($digits[$i], 10);
            $digits[$i] %= 10;
        }
        return self::normalizeInteger(implode('', array_reverse($digits)));
    }

    private static function dividePowerOfTenRounded(string $value, int $power): string
    {
        $value = str_pad($value, $power + 1, '0', STR_PAD_LEFT);
        $cut = strlen($value) - $power;
        $quotient = substr($value, 0, $cut);
        $firstDiscardedDigit = (int) $value[$cut];
        if ($firstDiscardedDigit >= 5) {
            $quotient = self::addIntegers($quotient, '1');
        }
        return self::normalizeInteger($quotient);
    }

    private static function formatScaled(string $value, int $scale): string
    {
        $value = str_pad(self::normalizeInteger($value), $scale + 1, '0', STR_PAD_LEFT);
        return substr($value, 0, -$scale) . '.' . substr($value, -$scale);
    }
}
