<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Session;

use FalconMedia\AgenticCheckout\Model\Api\ApiException;
use FalconMedia\AgenticCheckout\Model\Config;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Directory\Helper\Data as DirectoryHelper;
use Magento\Directory\Model\RegionFactory;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\CartManagementInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address\Rate;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Applies validated request data to a real quote. Only quote rows of the session are written.
 */
class QuoteBuilder
{
    /**
     * Initializes dependencies.
     *
     * @param CartManagementInterface $cartManagement
     * @param CartRepositoryInterface $cartRepository
     * @param ProductRepositoryInterface $productRepository
     * @param RegionFactory $regionFactory
     * @param Config $config
     * @param StoreManagerInterface $storeManager
     * @param DirectoryHelper $directory
     */
    public function __construct(
        private readonly CartManagementInterface $cartManagement,
        private readonly CartRepositoryInterface $cartRepository,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly RegionFactory $regionFactory,
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly DirectoryHelper $directory
    ) {
    }

    /**
     * Create quote.
     *
     * @return Quote
     */
    public function createQuote(): Quote
    {
        $quoteId = (int)$this->cartManagement->createEmptyCart();
        /** @var Quote $quote */
        $quote = $this->cartRepository->get($quoteId);
        $quote->setCustomerIsGuest(true);
        $quote->setCheckoutMethod('guest');

        return $quote;
    }

    /**
     * Load.
     *
     * @param int $quoteId
     * @return Quote
     */
    public function load(int $quoteId): Quote
    {
        /** @var Quote $quote */
        $quote = $this->cartRepository->get($quoteId);

        return $quote;
    }

    /**
     * Replaces the quote lines with the requested items. Returns messages for items that could not be added.
     *
     * @param Quote $quote
     * @param array $items
     * @param int $storeId
     * @return array<int, array{param: string, text: string}>
     */
    public function replaceItems(Quote $quote, array $items, int $storeId): array
    {
        $quote->removeAllItems();
        $problems = [];
        foreach ($items as $index => $item) {
            $param = '$.items[' . $index . ']';
            $product = $this->loadOrderableProduct((string)$item['id'], $storeId, $param);
            if (!$product->isSalable()) {
                $problems[] = ['param' => $param, 'text' => (string)__('The item is out of stock.')];
                continue;
            }
            try {
                $added = $quote->addProduct($product, new DataObject(['qty' => $item['quantity']]));
            } catch (LocalizedException $exception) {
                $problems[] = ['param' => $param, 'text' => strip_tags($exception->getMessage())];
                continue;
            }
            if (is_string($added)) {
                $problems[] = ['param' => $param, 'text' => strip_tags($added)];
            }
        }

        return $problems;
    }

    /**
     * Loads a product that may be sold through this store view. Every refusal looks like a missing item.
     *
     * @param string $sku
     * @param int $storeId
     * @param string $param
     * @return Product
     * @throws ApiException
     */
    private function loadOrderableProduct(string $sku, int $storeId, string $param): Product
    {
        try {
            /** @var Product $product */
            $product = $this->productRepository->get($sku, false, $storeId);
            $websiteId = (int)$this->storeManager->getStore($storeId)->getWebsiteId();
            $orderable = (int)$product->getStatus() === Status::STATUS_ENABLED
                && in_array($websiteId, array_map('intval', (array)$product->getWebsiteIds()), true)
                && ((int)$product->getVisibility() !== Visibility::VISIBILITY_NOT_VISIBLE
                    || $this->config->allowsHiddenProducts($storeId));
        } catch (NoSuchEntityException) {
            $orderable = false;
        }
        if (!$orderable) {
            throw new ApiException(
                400,
                ApiException::TYPE_INVALID_REQUEST,
                'invalid',
                __('The item does not exist.')->render(),
                $param . '.id'
            );
        }

        return $product;
    }

    /**
     * Apply buyer.
     *
     * @param Quote $quote
     * @param array $buyer
     */
    public function applyBuyer(Quote $quote, array $buyer): void
    {
        $quote->setCustomerEmail($buyer['email']);
        $quote->setCustomerFirstname($buyer['first_name']);
        $quote->setCustomerLastname($buyer['last_name']);
    }

    /**
     * Removes buyer contact data from the quote.
     *
     * @param Quote $quote
     */
    public function clearBuyer(Quote $quote): void
    {
        $quote->setCustomerEmail('');
        $quote->setCustomerFirstname('');
        $quote->setCustomerLastname('');
    }

    /**
     * Removes the shipping address and the chosen shipping method from the quote.
     *
     * @param Quote $quote
     */
    public function clearFulfillmentDetails(Quote $quote): void
    {
        $shipping = $quote->getShippingAddress();
        $shipping->addData([
            'firstname' => '', 'lastname' => '', 'street' => '', 'city' => '', 'postcode' => '',
            'country_id' => '', 'region' => '', 'region_id' => null, 'telephone' => '',
            'shipping_method' => '', 'shipping_description' => '',
        ]);
        $shipping->removeAllShippingRates();
    }

    /**
     * Apply fulfillment details.
     *
     * @param Quote $quote
     * @param array $details
     */
    public function applyFulfillmentDetails(Quote $quote, array $details): void
    {
        if (!isset($details['address'])) {
            return;
        }
        $address = $details['address'];
        [$first, $last] = $this->splitName((string)($address['name'] ?: ($details['name'] ?? '')));
        $shipping = $quote->getShippingAddress();
        $shipping->addData([
            'firstname' => $first,
            'lastname' => $last,
            'street' => array_values(array_filter([$address['line_one'], $address['line_two']])),
            'city' => $address['city'],
            'postcode' => $address['postal_code'],
            'country_id' => $address['country'],
            'telephone' => $details['phone_number'] ?? '-',
            'email' => $details['email'] ?? $quote->getCustomerEmail(),
        ]);
        $this->applyRegion($shipping, $address['state'], $address['country'], '$.fulfillment_details.address.state');
        $shipping->setCollectShippingRates(true);
    }

    /**
     * Copies the shipping address to billing, or uses the billing address of the payment data.
     *
     * @param Quote $quote
     * @param array|null $billing
     */
    public function applyBilling(Quote $quote, ?array $billing): void
    {
        $target = $quote->getBillingAddress();
        if ($billing === null) {
            $source = $quote->getShippingAddress();
            $target->addData([
                'firstname' => $source->getFirstname(),
                'lastname' => $source->getLastname(),
                'street' => $source->getStreet(),
                'city' => $source->getCity(),
                'region' => $source->getRegion(),
                'region_id' => $source->getRegionId(),
                'postcode' => $source->getPostcode(),
                'country_id' => $source->getCountryId(),
                'telephone' => $source->getTelephone() ?: '-',
            ]);

            return;
        }
        [$first, $last] = $this->splitName($billing['name']);
        $target->addData([
            'firstname' => $first,
            'lastname' => $last,
            'street' => array_values(array_filter([$billing['line_one'], $billing['line_two']])),
            'city' => $billing['city'],
            'postcode' => $billing['postal_code'],
            'country_id' => $billing['country'],
            'telephone' => $quote->getShippingAddress()->getTelephone() ?: '-',
        ]);
        $this->applyRegion($target, $billing['state'], $billing['country'], '$.payment_data.billing_address.state');
    }

    /**
     * Collects totals and rates, then applies the requested or only fulfillment option.
     *
     * @param Quote $quote
     * @param int $storeId
     * @param array|null $selection
     */
    public function collect(Quote $quote, int $storeId, ?array $selection): void
    {
        $quote->setTotalsCollectedFlag(false);
        $quote->collectTotals();
        if ($quote->isVirtual()) {
            return;
        }
        $shipping = $quote->getShippingAddress();
        if (!$shipping->getCountryId()) {
            return;
        }
        $shipping->setCollectShippingRates(true);
        $shipping->collectShippingRates();
        $offered = array_keys($this->shippingRates($quote, $storeId));
        $wanted = null;
        foreach ($selection ?? [] as $index => $option) {
            if ($option['type'] !== 'shipping') {
                continue;
            }
            if (!in_array($option['option_id'], $offered, true)) {
                throw new ApiException(
                    400,
                    ApiException::TYPE_INVALID_REQUEST,
                    'invalid',
                    __('The fulfillment option is not available.')->render(),
                    '$.selected_fulfillment_options[' . $index . '].option_id'
                );
            }
            $wanted = $option['option_id'];
        }
        $current = (string)$shipping->getShippingMethod();
        if ($wanted === null) {
            $wanted = in_array($current, $offered, true) ? $current : (count($offered) === 1 ? $offered[0] : '');
        }
        if ($wanted !== $current) {
            $shipping->setShippingMethod($wanted);
            $quote->setTotalsCollectedFlag(false);
            $quote->collectTotals();
        }
    }

    /**
     * Save.
     *
     * @param Quote $quote
     */
    public function save(Quote $quote): void
    {
        $this->syncShippingAssignments($quote);
        $this->cartRepository->save($quote);
    }

    /**
     * Copies the shipping method of the address into the loaded shipping assignment.
     *
     * The assignment keeps the method from the moment the quote was loaded and the repository would re-apply it,
     * which fails once the address or the method was changed or cleared in this request.
     *
     * @param Quote $quote
     */
    private function syncShippingAssignments(Quote $quote): void
    {
        $extension = $quote->getExtensionAttributes();
        $assignments = $extension !== null ? $extension->getShippingAssignments() : null;
        if (empty($assignments)) {
            return;
        }
        $method = (string)$quote->getShippingAddress()->getShippingMethod();
        foreach ($assignments as $assignment) {
            $assignment->getShipping()->setMethod($method !== '' ? $method : null);
        }
    }

    /**
     * Returns the offered shipping rates keyed by method code, limited to the allowed methods.
     *
     * @param Quote $quote
     * @param int $storeId
     * @return array<string, Rate>
     */
    public function shippingRates(Quote $quote, int $storeId): array
    {
        $allowed = $this->config->getAllowedShippingMethods($storeId);
        $rates = [];
        foreach ($quote->getShippingAddress()->getAllShippingRates() as $rate) {
            if ($rate->getErrorMessage() || ($allowed !== [] && !in_array($rate->getCode(), $allowed, true))) {
                continue;
            }
            $rates[(string)$rate->getCode()] = $rate;
        }

        return $rates;
    }

    /**
     * Split name.
     *
     * @param string $name
     * @return array{0: string, 1: string}
     */
    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), 2) ?: [];
        $first = $parts[0] ?? '';

        return [$first !== '' ? $first : '-', $parts[1] ?? ($first !== '' ? $first : '-')];
    }

    /**
     * Resolves the state to a directory region by code or name, ignoring a leading "<country>-".
     *
     * Countries that require a region reject a state that cannot be resolved.
     *
     * @param \Magento\Quote\Model\Quote\Address $address
     * @param string $state
     * @param string $country
     * @param string $param
     * @throws ApiException
     */
    private function applyRegion($address, string $state, string $country, string $param): void
    {
        $state = trim($state);
        $address->setRegionId(null);
        $address->setRegion($state);
        $required = $this->directory->isRegionRequired($country);
        if ($state === '') {
            $this->assertRegionOptional($required, 'missing', $param);

            return;
        }
        $code = preg_replace('/^' . preg_quote($country, '/') . '-/i', '', $state);
        $region = $this->regionFactory->create()->loadByCode($code, $country);
        if (!$region->getId()) {
            $region = $this->regionFactory->create()->loadByName($state, $country);
        }
        if ($region->getId()) {
            $address->setRegionId($region->getId());
            $address->setRegion($region->getName());

            return;
        }
        $this->assertRegionOptional($required, 'invalid', $param);
    }

    /**
     * Throws a field error when the country requires a region.
     *
     * @param bool $required
     * @param string $code
     * @param string $param
     * @throws ApiException
     */
    private function assertRegionOptional(bool $required, string $code, string $param): void
    {
        if ($required) {
            throw new ApiException(
                400,
                ApiException::TYPE_INVALID_REQUEST,
                $code,
                __('A valid state or region is required for this country.')->render(),
                $param
            );
        }
    }
}
