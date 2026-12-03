<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Test\Unit\Model\Payment;

use FalconMedia\AgenticCheckout\Api\PayUrlProviderInterface;
use FalconMedia\AgenticCheckout\Model\Payment\PayUrlProviderPool;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment;
use Magento\Store\Model\Store;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class PayUrlProviderPoolTest extends TestCase
{
    public function testEmptyPoolHasNoMethods(): void
    {
        $pool = new PayUrlProviderPool($this->createMock(LoggerInterface::class));

        $this->assertFalse($pool->has('checkmo'));
        $this->assertFalse($pool->has(''));
        $this->assertNull($pool->get('checkmo'));
        $this->assertSame([], $pool->getMethodCodes());
    }

    public function testRegisteredMethodIsAvailable(): void
    {
        $provider = $this->createMock(PayUrlProviderInterface::class);
        $pool = new PayUrlProviderPool($this->createMock(LoggerInterface::class), ['banktransfer' => $provider]);

        $this->assertTrue($pool->has('banktransfer'));
        $this->assertFalse($pool->has('checkmo'));
        $this->assertSame($provider, $pool->get('banktransfer'));
        $this->assertSame(['banktransfer'], $pool->getMethodCodes());
    }

    public function testFailingProviderFallsBackToBaseUrlAndLogs(): void
    {
        $provider = $this->createMock(PayUrlProviderInterface::class);
        $provider->method('getPayUrl')->willThrowException(new \RuntimeException('boom'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')
            ->with($this->anything(), ['class' => \RuntimeException::class, 'order_id' => 9]);

        $payment = $this->createMock(Payment::class);
        $payment->method('getMethod')->willReturn('banktransfer');
        $store = $this->createMock(Store::class);
        $store->method('getBaseUrl')->willReturn('https://shop.example/');
        $order = $this->createMock(Order::class);
        $order->method('getPayment')->willReturn($payment);
        $order->method('getStore')->willReturn($store);
        $order->method('getId')->willReturn(9);

        $pool = new PayUrlProviderPool($logger, ['banktransfer' => $provider]);

        $this->assertSame('https://shop.example/', $pool->resolveUrl($order));
    }
}
