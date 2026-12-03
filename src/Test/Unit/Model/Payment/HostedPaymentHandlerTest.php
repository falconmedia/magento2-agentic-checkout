<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Test\Unit\Model\Payment;

use FalconMedia\AgenticCheckout\Model\Api\ApiException;
use FalconMedia\AgenticCheckout\Model\Config;
use FalconMedia\AgenticCheckout\Model\Payment\HostedPaymentHandler;
use FalconMedia\AgenticCheckout\Model\Payment\PayUrlProviderPool;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use Magento\Quote\Api\CartManagementInterface;
use Magento\Quote\Api\Data\CartInterface;
use Magento\Quote\Api\Data\PaymentInterface;
use Magento\Quote\Api\Data\PaymentInterfaceFactory;
use Magento\Quote\Api\PaymentMethodManagementInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class HostedPaymentHandlerTest extends TestCase
{
    /**
     * @dataProvider availability
     */
    public function testAvailabilityNeedsAProviderAndAnActiveMethod(
        bool $hasProvider,
        bool $active,
        bool $expected
    ): void {
        $config = $this->createMock(Config::class);
        $config->method('getPaymentMethodCode')->willReturn('mollie_methods_ideal');
        $config->method('isPaymentMethodActive')->willReturn($active);
        $pool = $this->createMock(PayUrlProviderPool::class);
        $pool->method('has')->willReturn($hasProvider);

        $handler = $this->handler($config, $pool, $this->createMock(PaymentMethodManagementInterface::class));

        $this->assertSame($expected, $handler->isAvailable(1));
    }

    public static function availability(): array
    {
        return [
            'provider and active' => [true, true, true],
            'inactive method' => [true, false, false],
            'no provider' => [false, true, false],
        ];
    }

    public function testPlacementFailureReturnsTheRealReasonOnTheHandlerParam(): void
    {
        $config = $this->createMock(Config::class);
        $config->method('getPaymentMethodCode')->willReturn('mollie_methods_ideal');
        $management = $this->createMock(PaymentMethodManagementInterface::class);
        $management->method('set')->willThrowException(
            new LocalizedException(new Phrase('The requested Payment Method is not available.'))
        );
        $quote = $this->createMock(CartInterface::class);
        $quote->method('getId')->willReturn(55);

        try {
            $this->handler($config, $this->createMock(PayUrlProviderPool::class), $management, true)
                ->placeOrder($quote, [], null, 1);
            $this->fail('An ApiException was expected.');
        } catch (ApiException $exception) {
            $body = $exception->toBody();
            $this->assertSame('$.payment_data.handler_id', $body['param']);
            $this->assertStringContainsString('The requested Payment Method is not available.', $body['message']);
        }
    }

    private function handler(
        Config $config,
        PayUrlProviderPool $pool,
        PaymentMethodManagementInterface $management,
        bool $expectLog = false
    ): HostedPaymentHandler {
        $factory = $this->createMock(PaymentInterfaceFactory::class);
        $factory->method('create')->willReturn($this->createMock(PaymentInterface::class));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($expectLog ? $this->once() : $this->any())->method('warning')->with(
            $this->anything(),
            $this->callback(static fn (array $c): bool => $c['quote_id'] === 55 && isset($c['message']))
        );

        return new HostedPaymentHandler(
            $config,
            $this->createMock(CartManagementInterface::class),
            $management,
            $factory,
            $this->createMock(OrderRepositoryInterface::class),
            $pool,
            $logger
        );
    }
}
