<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Session;

use FalconMedia\AgenticCheckout\Model\Config;
use FalconMedia\AgenticCheckout\Model\Money;
use FalconMedia\AgenticCheckout\Model\Payment\HandlerPool;
use FalconMedia\AgenticCheckout\Model\Payment\PayUrlProviderPool;
use FalconMedia\AgenticCheckout\Model\Policy\CartPolicy;
use FalconMedia\AgenticCheckout\Model\Policy\PolicyInput;
use FalconMedia\AgenticCheckout\Model\Policy\Violation;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item;
use Magento\Sales\Model\Order;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Tax\Helper\Data as TaxHelper;

/**
 * Builds the authoritative ACP session object from a session row, its quote and optionally its order.
 */
class SessionPresenter
{
    /**
     * Initializes dependencies.
     *
     * @param Config $config
     * @param Money $money
     * @param CartPolicy $cartPolicy
     * @param StatusMapper $statusMapper
     * @param HandlerPool $handlerPool
     * @param PayUrlProviderPool $payUrls
     * @param QuoteBuilder $quoteBuilder
     * @param CustomerRepositoryInterface $customerRepository
     * @param StoreManagerInterface $storeManager
     * @param TaxHelper $taxHelper
     */
    public function __construct(
        private readonly Config $config,
        private readonly Money $money,
        private readonly CartPolicy $cartPolicy,
        private readonly StatusMapper $statusMapper,
        private readonly HandlerPool $handlerPool,
        private readonly PayUrlProviderPool $payUrls,
        private readonly QuoteBuilder $quoteBuilder,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly StoreManagerInterface $storeManager,
        private readonly TaxHelper $taxHelper
    ) {
    }

    /**
     * Present.
     *
     * @param array $row
     * @param Quote $quote
     * @param Order|null $order
     * @param array $problems
     * @return array<string, mixed>
     */
    public function present(array $row, Quote $quote, ?Order $order = null, array $problems = []): array
    {
        $storeId = (int)$row['store_id'];
        $currency = (string)$quote->getBaseCurrencyCode();
        $pick = static fn ($base, $display): float => (float)$base;
        $toMinor = fn (float $amount): int => $this->money->toMinorUnits($amount, $currency);

        $lines = [];
        $policyItems = [];
        $sums = ['base' => 0, 'discount' => 0, 'subtotal' => 0];
        $messages = $this->problemMessages($problems);
        foreach (array_values($quote->getAllVisibleItems()) as $item) {
            $line = $this->lineItem($item, $pick, $toMinor);
            $lines[] = $line;
            $sums['base'] += $line['base_amount'];
            $sums['discount'] += $line['discount'];
            $sums['subtotal'] += $line['subtotal'];
            $policyItems[] = [
                'sku' => (string)$item->getSku(),
                'type' => (string)$item->getProductType(),
                'virtual' => (bool)$item->getIsVirtual(),
                'backordered' => (float)$item->getBackorders() > 0,
            ];
            foreach ($this->itemErrors($item, count($lines) - 1) as $itemError) {
                $messages[] = $itemError;
            }
        }

        $needsShipping = !$quote->isVirtual();
        $address = $needsShipping ? $quote->getShippingAddress() : $quote->getBillingAddress();
        $method = $needsShipping ? (string)$address->getShippingMethod() : '';
        $options = $needsShipping ? $this->shippingOptions($quote, $storeId, $pick, $toMinor) : $this->digitalOptions();
        $selectedId = $needsShipping ? ($this->optionExists($options, $method) ? $method : '') : 'digital';
        if ($needsShipping && $options === [] && (string)$address->getCountryId() !== '') {
            $messages[] = [
                'type' => 'error',
                'code' => 'invalid',
                'param' => '$.fulfillment_details.address',
                'content_type' => 'plain',
                'content' => (string)__('No shipping method is available for this address.'),
            ];
        }

        $violations = $this->cartPolicy->evaluate(
            new PolicyInput(
                $policyItems,
                $needsShipping && $address->getCountryId() ? (string)$address->getCountryId() : null,
                $selectedId !== '' && $needsShipping ? $selectedId : null,
                (float)$quote->getBaseGrandTotal(),
                (string)$quote->getQuoteCurrencyCode() ?: (string)$quote->getBaseCurrencyCode(),
                (string)$quote->getBaseCurrencyCode(),
                $this->isRegisteredEmail($quote, $storeId)
            ),
            $storeId
        );
        $links = $this->config->getLinks($storeId);
        if ($this->config->areLinksRequired($storeId) && count($links) < 3) {
            $violations[] = new Violation('invalid', 'legal.links_missing');
        }
        foreach ($violations as $violation) {
            $messages[] = $this->violationMessage($violation);
        }

        $status = $this->statusMapper->map(
            (string)$row['state'],
            $lines !== [],
            $messages !== [],
            $needsShipping && (bool)$address->getCountryId(),
            $needsShipping,
            $selectedId !== ''
        );

        $session = [
            'id' => (string)$row['public_id'],
            'status' => $status,
            'currency' => strtolower($currency),
            'payment' => ['handlers' => $this->handlers($storeId)],
            'line_items' => $lines,
            'fulfillment_options' => $options,
            'totals' => $this->totals($sums, $quote, $address, $selectedId !== '', $pick, $toMinor),
            'messages' => $this->finalMessages($messages, $status, $order),
            'links' => $this->links($links),
        ];
        foreach (['buyer', 'fulfillment_details'] as $key) {
            $decoded = $row[$key] ? json_decode((string)$row[$key], true) : null;
            if (is_array($decoded) && $decoded !== []) {
                $session[$key] = $decoded;
            }
        }
        if ($selectedId !== '') {
            $session['selected_fulfillment_options'] = [[
                'type' => $needsShipping ? 'shipping' : 'digital',
                $needsShipping ? 'shipping' : 'digital' => [
                    'option_id' => $selectedId,
                    'item_ids' => array_values(array_unique(
                        array_map(static fn (array $line): string => $line['item']['id'], $lines)
                    )),
                ],
            ]];
        }
        if ($order !== null) {
            $session['order'] = [
                'id' => (string)$order->getIncrementId(),
                'checkout_session_id' => (string)$row['public_id'],
                'permalink_url' => $this->payUrls->resolveUrl($order),
            ];
        }

        return $session;
    }

    /**
     * Presents a canceled session whose quote has been removed.
     *
     * @param array $row
     * @return array<string, mixed>
     */
    public function presentCanceled(array $row): array
    {
        $storeId = (int)$row['store_id'];

        return [
            'id' => (string)$row['public_id'],
            'status' => StatusMapper::STATE_CANCELED,
            'currency' => strtolower((string)$this->storeManager->getStore($storeId)->getBaseCurrencyCode()),
            'payment' => ['handlers' => $this->handlers($storeId)],
            'line_items' => [],
            'fulfillment_options' => [],
            'totals' => [],
            'messages' => $this->finalMessages([], StatusMapper::STATE_CANCELED, null),
            'links' => $this->links($this->config->getLinks($storeId)),
        ];
    }

    /**
     * Presents a completed session from its order, for when the quote has been removed.
     *
     * @param array $row
     * @param Order $order
     * @return array<string, mixed>
     */
    public function presentFromOrder(array $row, Order $order): array
    {
        $storeId = (int)$row['store_id'];
        $currency = (string)$order->getBaseCurrencyCode();
        $toMinor = fn (float $amount): int => $this->money->toMinorUnits($amount, $currency);
        $lines = [];
        $sums = ['base' => 0, 'discount' => 0];
        foreach (array_values($order->getAllVisibleItems()) as $item) {
            $quantity = max(1, (int)$item->getQtyOrdered());
            $base = $toMinor((float)$item->getBaseRowTotal());
            $discount = $toMinor((float)$item->getBaseDiscountAmount());
            $tax = $toMinor((float)$item->getBaseTaxAmount());
            $lines[] = [
                'id' => 'line_item_' . (int)$item->getId(),
                'item' => ['id' => (string)$item->getSku(), 'quantity' => $quantity],
                'name' => (string)$item->getName(),
                'unit_amount' => intdiv($base, $quantity),
                'base_amount' => $base,
                'discount' => $discount,
                'subtotal' => $base - $discount,
                'tax' => $tax,
                'total' => $base - $discount + $tax,
            ];
            $sums['base'] += $base;
            $sums['discount'] += $discount;
        }
        $totals = [['type' => 'items_base_amount', 'display_text' => (string)__('Items'), 'amount' => $sums['base']]];
        if ($sums['discount'] > 0) {
            $totals[] = [
                'type' => 'items_discount',
                'display_text' => (string)__('Discount'),
                'amount' => $sums['discount'],
            ];
        }
        $totals[] = [
            'type' => 'subtotal',
            'display_text' => (string)__('Subtotal'),
            'amount' => $sums['base'] - $sums['discount'],
        ];
        if (!$order->getIsVirtual()) {
            $totals[] = [
                'type' => 'fulfillment',
                'display_text' => (string)__('Fulfillment'),
                'amount' => $toMinor((float)$order->getBaseShippingAmount()),
            ];
        }
        $totals[] = [
            'type' => 'tax',
            'display_text' => (string)__('Tax'),
            'amount' => $toMinor((float)$order->getBaseTaxAmount()),
        ];
        $totals[] = [
            'type' => 'total',
            'display_text' => (string)__('Total'),
            'amount' => $toMinor((float)$order->getBaseGrandTotal()),
        ];
        $session = [
            'id' => (string)$row['public_id'],
            'status' => StatusMapper::STATE_COMPLETED,
            'currency' => strtolower($currency),
            'payment' => ['handlers' => $this->handlers($storeId)],
            'line_items' => $lines,
            'fulfillment_options' => [],
            'totals' => $totals,
            'messages' => $this->finalMessages([], StatusMapper::STATE_COMPLETED, $order),
            'links' => $this->links($this->config->getLinks($storeId)),
            'order' => [
                'id' => (string)$order->getIncrementId(),
                'checkout_session_id' => (string)$row['public_id'],
                'permalink_url' => $this->payUrls->resolveUrl($order),
            ],
        ];
        foreach (['buyer', 'fulfillment_details'] as $key) {
            $decoded = $row[$key] ? json_decode((string)$row[$key], true) : null;
            if (is_array($decoded) && $decoded !== []) {
                $session[$key] = $decoded;
            }
        }

        return $session;
    }

    /**
     * Line item.
     *
     * @param Item $item
     * @param callable $pick
     * @param callable $toMinor
     * @return array<string, mixed>
     */
    private function lineItem(Item $item, callable $pick, callable $toMinor): array
    {
        $base = $toMinor($pick($item->getBaseRowTotal(), $item->getRowTotal()));
        $discount = $toMinor($pick($item->getBaseDiscountAmount(), $item->getDiscountAmount()));
        $tax = $toMinor($pick($item->getBaseTaxAmount(), $item->getTaxAmount()));
        $quantity = max(1, (int)$item->getQty());

        return [
            'id' => 'line_item_' . (int)$item->getId(),
            'item' => ['id' => (string)$item->getSku(), 'quantity' => $quantity],
            'name' => (string)$item->getName(),
            'unit_amount' => intdiv($base, $quantity),
            'base_amount' => $base,
            'discount' => $discount,
            'subtotal' => $base - $discount,
            'tax' => $tax,
            'total' => $base - $discount + $tax,
        ];
    }

    /**
     * Shipping options.
     *
     * @param Quote $quote
     * @param int $storeId
     * @param callable $pick
     * @param callable $toMinor
     * @return array<int, array<string, mixed>>
     */
    private function shippingOptions(Quote $quote, int $storeId, callable $pick, callable $toMinor): array
    {
        $options = [];
        $rate = (float)$quote->getBaseToQuoteRate() ?: 1.0;
        foreach ($this->quoteBuilder->shippingRates($quote, $storeId) as $code => $shippingRate) {
            $price = (float)$this->taxHelper->getShippingPrice(
                (float)$shippingRate->getPrice(),
                false,
                $quote->getShippingAddress()
            );
            $amount = $toMinor($pick($price, $price * $rate));
            $options[] = [
                'type' => 'shipping',
                'id' => $code,
                'title' => trim($shippingRate->getCarrierTitle() . ' - ' . $shippingRate->getMethodTitle(), ' -'),
                'carrier' => (string)$shippingRate->getCarrierTitle(),
                'totals' => [['type' => 'total', 'display_text' => (string)__('Shipping'), 'amount' => $amount]],
            ];
        }

        return $options;
    }

    /**
     * Digital options.
     *
     * @return array<int, array<string, mixed>>
     */
    private function digitalOptions(): array
    {
        return [[
            'type' => 'digital',
            'id' => 'digital',
            'title' => (string)__('Digital delivery'),
            'totals' => [['type' => 'total', 'display_text' => (string)__('Digital delivery'), 'amount' => 0]],
        ]];
    }

    /**
     * Option exists.
     *
     * @param array $options
     * @param string $id
     * @return bool
     */
    private function optionExists(array $options, string $id): bool
    {
        return $id !== '' && in_array($id, array_column($options, 'id'), true);
    }

    /**
     * Totals.
     *
     * @param array $sums
     * @param Quote $quote
     * @param \Magento\Quote\Model\Quote\Address $address
     * @param bool $hasFulfillment
     * @param callable $pick
     * @param callable $toMinor
     * @return array<int, array<string, mixed>>
     */
    private function totals(
        array $sums,
        Quote $quote,
        \Magento\Quote\Model\Quote\Address $address,
        bool $hasFulfillment,
        callable $pick,
        callable $toMinor
    ): array {
        $totals = [['type' => 'items_base_amount', 'display_text' => (string)__('Items'), 'amount' => $sums['base']]];
        if ($sums['discount'] > 0) {
            $totals[] = [
                'type' => 'items_discount',
                'display_text' => (string)__('Discount'),
                'amount' => $sums['discount'],
            ];
        }
        $totals[] = ['type' => 'subtotal', 'display_text' => (string)__('Subtotal'), 'amount' => $sums['subtotal']];
        if ($hasFulfillment) {
            $totals[] = [
                'type' => 'fulfillment',
                'display_text' => (string)__('Fulfillment'),
                'amount' => $toMinor($pick($address->getBaseShippingAmount(), $address->getShippingAmount())),
            ];
        }
        $totals[] = [
            'type' => 'tax',
            'display_text' => (string)__('Tax'),
            'amount' => $toMinor($pick($address->getBaseTaxAmount(), $address->getTaxAmount())),
        ];
        $totals[] = [
            'type' => 'total',
            'display_text' => (string)__('Total'),
            'amount' => $toMinor($pick($quote->getBaseGrandTotal(), $quote->getGrandTotal())),
        ];

        return $totals;
    }

    /**
     * Handlers.
     *
     * @param int $storeId
     * @return array<int, array<string, mixed>>
     */
    private function handlers(int $storeId): array
    {
        return array_map(
            static fn ($handler): array => $handler->describe($storeId),
            $this->handlerPool->getAvailable($storeId)
        );
    }

    /**
     * Links.
     *
     * @param array $links
     * @return array<int, array{type: string, url: string}>
     */
    private function links(array $links): array
    {
        $out = [];
        foreach ($links as $type => $url) {
            $out[] = ['type' => $type, 'url' => $url];
        }

        return $out;
    }

    /**
     * Problem messages.
     *
     * @param array $problems
     * @return array<int, array<string, mixed>>
     */
    private function problemMessages(array $problems): array
    {
        return array_map(
            static fn (array $problem): array => [
                'type' => 'error',
                'code' => 'out_of_stock',
                'param' => $problem['param'],
                'content_type' => 'plain',
                'content' => $problem['text'],
            ],
            $problems
        );
    }

    /**
     * Item errors.
     *
     * @param Item $item
     * @param int $index
     * @return array<int, array<string, mixed>>
     */
    private function itemErrors(Item $item, int $index): array
    {
        if (!$item->getHasError()) {
            return [];
        }
        $stock = false;
        foreach ((array)$item->getErrorInfos() as $info) {
            $stock = $stock || ($info['origin'] ?? '') === 'cataloginventory';
        }

        return [[
            'type' => 'error',
            'code' => $stock ? 'out_of_stock' : 'invalid',
            'param' => '$.items[' . $index . ']',
            'content_type' => 'plain',
            'content' => strip_tags((string)$item->getMessage()),
        ]];
    }

    /**
     * Violation message.
     *
     * @param Violation $violation
     * @return array<string, mixed>
     */
    private function violationMessage(Violation $violation): array
    {
        $message = [
            'type' => 'error',
            'code' => $violation->messageCode,
            'content_type' => 'plain',
            'content' => (string)__($violation->key, ...array_values($violation->params)),
        ];
        if ($violation->param !== null) {
            $message['param'] = $violation->param;
        }

        return $message;
    }

    /**
     * Final messages.
     *
     * @param array $messages
     * @param string $status
     * @param Order|null $order
     * @return array<int, array<string, mixed>>
     */
    private function finalMessages(array $messages, string $status, ?Order $order): array
    {
        if ($status === StatusMapper::STATE_CANCELED) {
            $messages[] = [
                'type' => 'info',
                'content_type' => 'plain',
                'content' => (string)__('Checkout session has been canceled.'),
            ];
        }
        if ($order !== null && $status === StatusMapper::STATE_COMPLETED) {
            $messages[] = [
                'type' => 'info',
                'content_type' => 'plain',
                'content' => (string)__(
                    'The order is placed. The buyer completes payment on the store through the order link.'
                ),
            ];
        }

        return $messages;
    }

    /**
     * Is registered email.
     *
     * @param Quote $quote
     * @param int $storeId
     * @return bool
     */
    private function isRegisteredEmail(Quote $quote, int $storeId): bool
    {
        $email = (string)$quote->getCustomerEmail();
        if ($this->config->isGuestOnly($storeId) || $email === '') {
            return false;
        }
        try {
            $websiteId = (int)$this->storeManager->getStore($storeId)->getWebsiteId();
            $this->customerRepository->get($email, $websiteId);

            return true;
        } catch (NoSuchEntityException) {
            return false;
        } catch (LocalizedException) {
            return false;
        }
    }
}
