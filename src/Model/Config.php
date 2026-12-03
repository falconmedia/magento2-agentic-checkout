<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Reads the falconmedia_agentic_checkout settings for a store view.
 */
class Config
{
    private const SECTION = 'falconmedia_agentic_checkout/';

    /**
     * Initializes dependencies.
     *
     * @param ScopeConfigInterface $scopeConfig
     * @param EncryptorInterface $encryptor
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly EncryptorInterface $encryptor
    ) {
    }

    /**
     * Is enabled.
     *
     * @param int $storeId
     * @return bool
     */
    public function isEnabled(int $storeId): bool
    {
        return $this->flag('general/enabled', $storeId);
    }

    /**
     * Returns the base path with a leading slash and without a trailing slash.
     *
     * @param int $storeId
     * @return string
     */
    public function getBasePath(int $storeId): string
    {
        $path = '/' . trim($this->string('general/base_path', $storeId), '/');

        return $path === '/' ? '/acp/v1' : $path;
    }

    /**
     * Is discovery enabled.
     *
     * @param int $storeId
     * @return bool
     */
    public function isDiscoveryEnabled(int $storeId): bool
    {
        return $this->flag('general/discovery_enabled', $storeId);
    }

    /**
     * Get session ttl minutes.
     *
     * @param int $storeId
     * @return int
     */
    public function getSessionTtlMinutes(int $storeId): int
    {
        return max(1, (int)$this->string('general/session_ttl', $storeId));
    }

    /**
     * Is signature required.
     *
     * @param int $storeId
     * @return bool
     */
    public function isSignatureRequired(int $storeId): bool
    {
        return $this->flag('general/signature_required', $storeId);
    }

    /**
     * Get signature skew seconds.
     *
     * @param int $storeId
     * @return int
     */
    public function getSignatureSkewSeconds(int $storeId): int
    {
        return max(1, (int)$this->string('general/signature_skew', $storeId));
    }

    /**
     * Get rate limit per minute.
     *
     * @param int $storeId
     * @return int
     */
    public function getRateLimitPerMinute(int $storeId): int
    {
        return max(0, (int)$this->string('general/rate_limit', $storeId));
    }

    /**
     * Whether every order is a guest order. When false, an email that belongs to a customer account must sign in.
     *
     * @param int $storeId
     * @return bool
     */
    public function isGuestOnly(int $storeId): bool
    {
        return $this->flag('general/guest_only', $storeId);
    }

    /**
     * Get allowed product types.
     *
     * @param int $storeId
     * @return string[]
     */
    public function getAllowedProductTypes(int $storeId): array
    {
        return $this->csv('catalog/product_types', $storeId);
    }

    /**
     * Allows backorders.
     *
     * @param int $storeId
     * @return bool
     */
    public function allowsBackorders(int $storeId): bool
    {
        return $this->flag('catalog/allow_backorders', $storeId);
    }

    /**
     * Allows virtual products.
     *
     * @param int $storeId
     * @return bool
     */
    public function allowsVirtualProducts(int $storeId): bool
    {
        return $this->flag('catalog/allow_virtual', $storeId);
    }

    /**
     * Get allowed shipping methods.
     *
     * @param int $storeId
     * @return string[]
     */
    public function getAllowedShippingMethods(int $storeId): array
    {
        return $this->csv('fulfillment/shipping_methods', $storeId);
    }

    /**
     * Get minimum total.
     *
     * @param int $storeId
     * @return float
     */
    public function getMinimumTotal(int $storeId): float
    {
        return max(0.0, (float)$this->string('limits/min_total', $storeId));
    }

    /**
     * Get maximum total.
     *
     * @param int $storeId
     * @return float
     */
    public function getMaximumTotal(int $storeId): float
    {
        return max(0.0, (float)$this->string('limits/max_total', $storeId));
    }

    /**
     * Get allowed countries.
     *
     * @param int $storeId
     * @return string[]
     */
    public function getAllowedCountries(int $storeId): array
    {
        return array_map('strtoupper', $this->csv('limits/countries', $storeId));
    }

    /**
     * Are links required.
     *
     * @param int $storeId
     * @return bool
     */
    public function areLinksRequired(int $storeId): bool
    {
        return $this->flag('legal/require_links', $storeId);
    }

    /**
     * Whether products hidden from the catalog and search may be ordered.
     *
     * @param int $storeId
     * @return bool
     */
    public function allowsHiddenProducts(int $storeId): bool
    {
        return $this->flag('catalog/allow_hidden', $storeId);
    }

    /**
     * Maximum number of open sessions one client may hold per store view.
     *
     * @param int $storeId
     * @return int
     */
    public function getMaxOpenSessions(int $storeId): int
    {
        return max(0, (int)$this->string('limits/max_open_sessions', $storeId));
    }

    /**
     * Whether exception messages may be written to the log.
     *
     * @param int $storeId
     * @return bool
     */
    public function isDebugLogging(int $storeId): bool
    {
        return $this->flag('general/debug_logging', $storeId);
    }

    /**
     * Get links.
     *
     * @param int $storeId
     * @return array<string, string> link type => URL, only for configured links
     */
    public function getLinks(int $storeId): array
    {
        $links = [
            'terms_of_use' => $this->string('legal/terms_url', $storeId),
            'privacy_policy' => $this->string('legal/privacy_url', $storeId),
            'return_policy' => $this->string('legal/return_url', $storeId),
        ];

        return array_filter($links, static fn (string $url): bool => $url !== '');
    }

    /**
     * Get payment method code.
     *
     * @param int $storeId
     * @return string
     */
    public function getPaymentMethodCode(int $storeId): string
    {
        return $this->string('payment/method_code', $storeId);
    }

    /**
     * Whether the payment method is enabled for the store view.
     *
     * @param string $methodCode
     * @param int $storeId
     * @return bool
     */
    public function isPaymentMethodActive(string $methodCode, int $storeId): bool
    {
        return $methodCode !== ''
            && $this->scopeConfig->isSetFlag(
                'payment/' . $methodCode . '/active',
                ScopeInterface::SCOPE_STORE,
                $storeId
            );
    }

    /**
     * Minutes after which an unpaid order of a checkout session is canceled; 0 disables the cancellation.
     *
     * @param int $storeId
     * @return int
     */
    public function getUnpaidOrderLifetimeMinutes(int $storeId): int
    {
        return max(0, (int)$this->string('payment/unpaid_lifetime_minutes', $storeId));
    }

    /**
     * Minutes until the payment provider expires the payment itself, or 0 when the method has no due date.
     *
     * @param string $methodCode
     * @param int $storeId
     * @return int
     */
    public function getPaymentDueMinutes(string $methodCode, int $storeId): int
    {
        $days = (float)$this->scopeConfig->getValue(
            'payment/' . $methodCode . '/days_before_expire',
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return $days > 0 ? (int)round($days * 1440) : 0;
    }

    /**
     * Get order status.
     *
     * @param int $storeId
     * @return string
     */
    public function getOrderStatus(int $storeId): string
    {
        return $this->string('payment/order_status', $storeId);
    }

    /**
     * Get webhook url.
     *
     * @param int $storeId
     * @return string
     */
    public function getWebhookUrl(int $storeId): string
    {
        return $this->string('webhook/url', $storeId);
    }

    /**
     * Get webhook secret.
     *
     * @param int $storeId
     * @return string
     */
    public function getWebhookSecret(int $storeId): string
    {
        $value = $this->string('webhook/secret', $storeId);

        return $value === '' ? '' : $this->encryptor->decrypt($value);
    }

    /**
     * Is webhook event enabled.
     *
     * @param string $event
     * @param int $storeId
     * @return bool
     */
    public function isWebhookEventEnabled(string $event, int $storeId): bool
    {
        return in_array($event, $this->csv('webhook/events', $storeId), true);
    }

    /**
     * Flag.
     *
     * @param string $path
     * @param int $storeId
     * @return bool
     */
    private function flag(string $path, int $storeId): bool
    {
        return $this->scopeConfig->isSetFlag(self::SECTION . $path, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * String.
     *
     * @param string $path
     * @param int $storeId
     * @return string
     */
    private function string(string $path, int $storeId): string
    {
        return trim((string)$this->scopeConfig->getValue(self::SECTION . $path, ScopeInterface::SCOPE_STORE, $storeId));
    }

    /**
     * Csv.
     *
     * @param string $path
     * @param int $storeId
     * @return string[]
     */
    private function csv(string $path, int $storeId): array
    {
        $value = $this->string($path, $storeId);

        return $value === '' ? [] : array_values(array_filter(array_map('trim', explode(',', $value))));
    }
}
