<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Policy;

use FalconMedia\AgenticCheckout\Model\Config;

/**
 * Applies the store view settings to a cart and lists every rule it breaks.
 */
class CartPolicy
{
    /**
     * Initializes dependencies.
     *
     * @param Config $config
     */
    public function __construct(private readonly Config $config)
    {
    }

    /**
     * Evaluate.
     *
     * @param PolicyInput $input
     * @param int $storeId
     * @return Violation[]
     */
    public function evaluate(PolicyInput $input, int $storeId): array
    {
        $violations = [];
        $allowedTypes = $this->config->getAllowedProductTypes($storeId);
        foreach ($input->items as $index => $item) {
            $path = '$.items[' . $index . ']';
            if (!in_array($item['type'], $allowedTypes, true)) {
                $violations[] = new Violation('invalid', 'product.type_not_allowed', ['sku' => $item['sku']], $path);
            }
            if ($item['virtual'] && !$this->config->allowsVirtualProducts($storeId)) {
                $violations[] = new Violation('invalid', 'product.virtual_not_allowed', ['sku' => $item['sku']], $path);
            }
            if ($item['backordered'] && !$this->config->allowsBackorders($storeId)) {
                $violations[] = new Violation(
                    'out_of_stock',
                    'product.backorder_not_allowed',
                    ['sku' => $item['sku']],
                    $path
                );
            }
        }
        $violations = array_merge($violations, $this->evaluateDestination($input, $storeId));
        $violations = array_merge($violations, $this->evaluateTotals($input, $storeId));
        if (!$this->config->isGuestOnly($storeId) && $input->registeredCustomerEmail) {
            $violations[] = new Violation('requires_sign_in', 'buyer.requires_sign_in', [], '$.buyer.email');
        }
        if ($input->currency !== $input->baseCurrency) {
            $violations[] = new Violation('invalid', 'currency.not_supported', ['currency' => $input->currency]);
        }

        return $violations;
    }

    /**
     * Evaluate destination.
     *
     * @param PolicyInput $input
     * @param int $storeId
     * @return Violation[]
     */
    private function evaluateDestination(PolicyInput $input, int $storeId): array
    {
        $violations = [];
        $countries = $this->config->getAllowedCountries($storeId);
        if ($input->shippingCountry !== null && $countries !== []
            && !in_array(strtoupper($input->shippingCountry), $countries, true)
        ) {
            $violations[] = new Violation(
                'invalid',
                'fulfillment.country_not_allowed',
                ['country' => $input->shippingCountry],
                '$.fulfillment_details.address.country'
            );
        }
        $methods = $this->config->getAllowedShippingMethods($storeId);
        if ($input->selectedShippingMethod !== null && $methods !== []
            && !in_array($input->selectedShippingMethod, $methods, true)
        ) {
            $violations[] = new Violation(
                'invalid',
                'fulfillment.method_not_allowed',
                [],
                '$.selected_fulfillment_options'
            );
        }

        return $violations;
    }

    /**
     * Evaluate totals.
     *
     * @param PolicyInput $input
     * @param int $storeId
     * @return Violation[]
     */
    private function evaluateTotals(PolicyInput $input, int $storeId): array
    {
        $violations = [];
        $min = $this->config->getMinimumTotal($storeId);
        $max = $this->config->getMaximumTotal($storeId);
        if ($input->items !== [] && $min > 0 && $input->baseGrandTotal < $min) {
            $violations[] = new Violation('invalid', 'order.below_minimum', ['minimum' => $min]);
        }
        if ($max > 0 && $input->baseGrandTotal > $max) {
            $violations[] = new Violation('invalid', 'order.above_maximum', ['maximum' => $max]);
        }

        return $violations;
    }
}
