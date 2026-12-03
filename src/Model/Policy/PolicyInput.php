<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Policy;

/**
 * Facts about a cart that the policy evaluates, free of Magento classes.
 */
class PolicyInput
{
    /**
     * Initializes dependencies.
     *
     * @param array $items
     * @param string|null $shippingCountry
     * @param string|null $selectedShippingMethod
     * @param float $baseGrandTotal
     * @param string $currency
     * @param string $baseCurrency
     * @param bool $registeredCustomerEmail
     */
    public function __construct(
        public readonly array $items,
        public readonly ?string $shippingCountry,
        public readonly ?string $selectedShippingMethod,
        public readonly float $baseGrandTotal,
        public readonly string $currency,
        public readonly string $baseCurrency,
        public readonly bool $registeredCustomerEmail
    ) {
    }
}
