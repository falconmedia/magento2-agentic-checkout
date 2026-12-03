<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Test\Unit\Model\Policy;

use FalconMedia\AgenticCheckout\Model\Config;
use FalconMedia\AgenticCheckout\Model\Policy\CartPolicy;
use FalconMedia\AgenticCheckout\Model\Policy\PolicyInput;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CartPolicyTest extends TestCase
{
    /**
     * @var Config|MockObject $config
     */
    private Config|MockObject $config;
    /**
     * @var CartPolicy $policy
     */
    private CartPolicy $policy;

    protected function setUp(): void
    {
        $this->config = $this->createMock(Config::class);
        $this->config->method('getAllowedProductTypes')->willReturn(['simple']);
        $this->config->method('allowsVirtualProducts')->willReturn(false);
        $this->config->method('allowsBackorders')->willReturn(false);
        $this->config->method('getAllowedCountries')->willReturn([]);
        $this->config->method('getAllowedShippingMethods')->willReturn([]);
        $this->config->method('getMinimumTotal')->willReturn(0.0);
        $this->config->method('getMaximumTotal')->willReturn(0.0);
        $this->config->method('isGuestOnly')->willReturn(true);
        $this->policy = new CartPolicy($this->config);
    }

    private function input(array $overrides = []): PolicyInput
    {
        $item = array_merge(
            ['sku' => 'A', 'type' => 'simple', 'virtual' => false, 'backordered' => false],
            $overrides['item'] ?? []
        );

        return new PolicyInput(
            [$item],
            $overrides['country'] ?? 'NL',
            $overrides['method'] ?? 'flatrate_flatrate',
            $overrides['total'] ?? 50.0,
            $overrides['currency'] ?? 'EUR',
            $overrides['baseCurrency'] ?? 'EUR',
            $overrides['registered'] ?? false
        );
    }

    private function keys(PolicyInput $input): array
    {
        return array_map(static fn($violation) => $violation->key, $this->policy->evaluate($input, 1));
    }

    public function testCleanCartHasNoViolations(): void
    {
        $this->assertSame([], $this->keys($this->input()));
    }

    public function testDisallowedProductTypeIsRejected(): void
    {
        $this->assertSame(['product.type_not_allowed'], $this->keys($this->input(['item' => ['type' => 'bundle']])));
    }

    public function testVirtualProductRejectedByDefault(): void
    {
        $keys = $this->keys($this->input(['item' => ['virtual' => true]]));
        $this->assertContains('product.virtual_not_allowed', $keys);
    }

    public function testBackorderRejectedByDefault(): void
    {
        $this->assertSame(
            ['product.backorder_not_allowed'],
            $this->keys($this->input(['item' => ['backordered' => true]]))
        );
    }

    public function testCountryAllowlistRejectsOtherCountries(): void
    {
        $config = $this->createMock(Config::class);
        $config->method('getAllowedProductTypes')->willReturn(['simple']);
        $config->method('getAllowedCountries')->willReturn(['NL', 'BE']);
        $config->method('isGuestOnly')->willReturn(true);
        $policy = new CartPolicy($config);

        $keys = array_map(
            static fn($violation) => $violation->key,
            $policy->evaluate($this->input(['country' => 'DE']), 1)
        );
        $this->assertSame(['fulfillment.country_not_allowed'], $keys);
        $this->assertSame([], $policy->evaluate($this->input(['country' => 'be']), 1));
    }

    public function testShippingMethodAllowlist(): void
    {
        $config = $this->createMock(Config::class);
        $config->method('getAllowedProductTypes')->willReturn(['simple']);
        $config->method('getAllowedShippingMethods')->willReturn(['tablerate_bestway']);
        $config->method('isGuestOnly')->willReturn(true);
        $policy = new CartPolicy($config);

        $violations = $policy->evaluate($this->input(), 1);
        $this->assertCount(1, $violations);
        $this->assertSame('fulfillment.method_not_allowed', $violations[0]->key);
    }

    public function testMinimumAndMaximumTotals(): void
    {
        $config = $this->createMock(Config::class);
        $config->method('getAllowedProductTypes')->willReturn(['simple']);
        $config->method('getMinimumTotal')->willReturn(25.0);
        $config->method('getMaximumTotal')->willReturn(100.0);
        $config->method('isGuestOnly')->willReturn(true);
        $policy = new CartPolicy($config);

        $this->assertSame('order.below_minimum', $policy->evaluate($this->input(['total' => 10.0]), 1)[0]->key);
        $this->assertSame('order.above_maximum', $policy->evaluate($this->input(['total' => 101.0]), 1)[0]->key);
        $this->assertSame([], $policy->evaluate($this->input(['total' => 25.0]), 1));
        $this->assertSame([], $policy->evaluate($this->input(['total' => 100.0]), 1));
    }

    public function testRegisteredCustomerEmailRequiresSignInWhenGuestOnlyIsOff(): void
    {
        $config = $this->createMock(Config::class);
        $config->method('getAllowedProductTypes')->willReturn(['simple']);
        $config->method('isGuestOnly')->willReturn(false);
        $policy = new CartPolicy($config);

        $violations = $policy->evaluate($this->input(['registered' => true]), 1);
        $this->assertSame('buyer.requires_sign_in', $violations[0]->key);
        $this->assertSame([], $this->keys($this->input(['registered' => true])));
    }

    public function testForeignCurrencyIsRejected(): void
    {
        $this->assertSame(['currency.not_supported'], $this->keys($this->input(['currency' => 'USD'])));
    }
}
