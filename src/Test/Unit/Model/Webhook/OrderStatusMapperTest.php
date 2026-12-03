<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Test\Unit\Model\Webhook;

use FalconMedia\AgenticCheckout\Model\Webhook\OrderStatusMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OrderStatusMapperTest extends TestCase
{
    #[DataProvider('cases')]
    public function testMapsMagentoStateToAcpStatus(string $state, bool $shipment, string $expected): void
    {
        $this->assertSame($expected, (new OrderStatusMapper())->map($state, $shipment));
    }

    public static function cases(): array
    {
        return [
            ['new', false, 'created'],
            ['pending_payment', false, 'created'],
            ['processing', false, 'confirmed'],
            ['processing', true, 'shipped'],
            ['complete', true, 'fulfilled'],
            ['canceled', false, 'canceled'],
            ['closed', true, 'canceled'],
            ['holded', false, 'manual_review'],
            ['payment_review', false, 'manual_review'],
            ['something_custom', false, 'created'],
        ];
    }
}
