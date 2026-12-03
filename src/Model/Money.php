<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model;

/**
 * Converts decimal amounts to integer minor units using ISO 4217 exponents.
 */
class Money
{
    private const ZERO_DECIMAL = [
        'BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'UYI', 'VND', 'VUV', 'XAF',
        'XOF', 'XPF',
    ];
    private const THREE_DECIMAL = ['BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND'];

    /**
     * Precision.
     *
     * @param string $currencyCode
     * @return int
     */
    public function precision(string $currencyCode): int
    {
        $code = strtoupper($currencyCode);
        if (in_array($code, self::ZERO_DECIMAL, true)) {
            return 0;
        }

        return in_array($code, self::THREE_DECIMAL, true) ? 3 : 2;
    }

    /**
     * Rounds half away from zero at the currency precision, then shifts to minor units.
     *
     * @param float|int|string|null $amount
     * @param string $currencyCode
     * @return int
     */
    public function toMinorUnits(float|int|string|null $amount, string $currencyCode): int
    {
        $precision = $this->precision($currencyCode);
        $fixed = number_format((float)$amount, $precision, '.', '');

        return (int)str_replace('.', '', $fixed);
    }
}
