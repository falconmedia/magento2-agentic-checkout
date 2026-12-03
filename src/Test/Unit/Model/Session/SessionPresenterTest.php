<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Test\Unit\Model\Session;

use FalconMedia\AgenticCheckout\Model\Config;
use FalconMedia\AgenticCheckout\Model\Money;
use FalconMedia\AgenticCheckout\Model\Payment\HandlerPool;
use FalconMedia\AgenticCheckout\Model\Payment\PayUrlProviderPool;
use FalconMedia\AgenticCheckout\Model\Policy\CartPolicy;
use FalconMedia\AgenticCheckout\Model\Session\QuoteBuilder;
use FalconMedia\AgenticCheckout\Model\Session\SessionPresenter;
use FalconMedia\AgenticCheckout\Model\Session\StatusMapper;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\DataObject;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Tax\Helper\Data as TaxHelper;
use PHPUnit\Framework\TestCase;

class SessionPresenterTest extends TestCase
{
    public function testShippingOptionAmountIsTheNetPriceFromTheTaxHelper(): void
    {
        $address = new DataObject();
        $quote = $this->getMockBuilder(Quote::class)->disableOriginalConstructor()
            ->onlyMethods(['getShippingAddress'])->addMethods(['getBaseToQuoteRate'])->getMock();
        $quote->method('getShippingAddress')->willReturn($address);
        $quote->method('getBaseToQuoteRate')->willReturn(1.0);
        $rate = new DataObject(['price' => 12.10, 'carrier_title' => 'Post', 'method_title' => 'Standard']);
        $builder = $this->createMock(QuoteBuilder::class);
        $builder->method('shippingRates')->willReturn(['post_std' => $rate]);
        $tax = $this->createMock(TaxHelper::class);
        $tax->expects($this->once())->method('getShippingPrice')->with(12.10, false, $address)->willReturn(10.0);

        $options = $this->invoke($this->presenter($builder, $tax), 'shippingOptions', [
            $quote,
            1,
            static fn (float $base, float $quoteAmount): float => $base,
            static fn (float $amount): int => (int)round($amount * 100),
        ]);

        $this->assertSame('post_std', $options[0]['id']);
        $this->assertSame(1000, $options[0]['totals'][0]['amount']);
    }

    private function presenter(QuoteBuilder $builder, TaxHelper $tax): SessionPresenter
    {
        return new SessionPresenter(
            $this->createMock(Config::class),
            $this->createMock(Money::class),
            $this->createMock(CartPolicy::class),
            $this->createMock(StatusMapper::class),
            $this->createMock(HandlerPool::class),
            $this->createMock(PayUrlProviderPool::class),
            $builder,
            $this->createMock(CustomerRepositoryInterface::class),
            $this->createMock(StoreManagerInterface::class),
            $tax
        );
    }

    private function invoke(object $object, string $method, array $args): mixed
    {
        $reflection = new \ReflectionMethod($object, $method);
        $reflection->setAccessible(true);

        return $reflection->invokeArgs($object, $args);
    }
}
