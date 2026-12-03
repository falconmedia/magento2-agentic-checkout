<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Test\Unit\Model;

use FalconMedia\AgenticCheckout\Model\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    #[DataProvider('cases')]
    public function testConvertsToMinorUnits(float|int|string|null $amount, string $currency, int $expected): void
    {
        $this->assertSame($expected, (new Money())->toMinorUnits($amount, $currency));
    }

    public static function cases(): array
    {
        return [
            'eur whole' => [10, 'EUR', 1000],
            'eur float noise' => [19.99, 'EUR', 1999],
            'eur classic float trap' => [1.005, 'EUR', 101],
            'eur string' => ['0.29', 'EUR', 29],
            'eur 0.1+0.2' => [0.1 + 0.2, 'EUR', 30],
            'jpy zero decimals' => [1234, 'JPY', 1234],
            'jpy lowercase code' => [1234.4, 'jpy', 1234],
            'kwd three decimals' => [1.2345, 'KWD', 1235],
            'negative' => [-5.55, 'EUR', -555],
            'null' => [null, 'EUR', 0],
            'zero' => [0, 'USD', 0],
            'large' => [1234567.89, 'EUR', 123456789],
        ];
    }

    public function testPrecision(): void
    {
        $money = new Money();
        $this->assertSame(2, $money->precision('EUR'));
        $this->assertSame(0, $money->precision('JPY'));
        $this->assertSame(3, $money->precision('KWD'));
    }
}
