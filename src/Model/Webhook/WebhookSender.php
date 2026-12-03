<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Webhook;

use FalconMedia\AgenticCheckout\Model\Config;
use FalconMedia\AgenticCheckout\Model\Security\SignatureVerifier;
use Magento\Framework\HTTP\Client\CurlFactory;

/**
 * Delivers one signed webhook. The connection is pinned to a checked public address and redirects are not followed.
 */
class WebhookSender
{
    /**
     * Initializes dependencies.
     *
     * @param Config $config
     * @param UrlGuard $urlGuard
     * @param SignatureVerifier $signer
     * @param CurlFactory $curlFactory
     */
    public function __construct(
        private readonly Config $config,
        private readonly UrlGuard $urlGuard,
        private readonly SignatureVerifier $signer,
        private readonly CurlFactory $curlFactory
    ) {
    }

    /**
     * Returns null on success or a short error text.
     *
     * @param int $storeId
     * @param string $payload
     * @return string|null
     */
    public function send(int $storeId, string $payload): ?string
    {
        $url = $this->config->getWebhookUrl($storeId);
        $secret = $this->config->getWebhookSecret($storeId);
        if ($url === '' || $secret === '') {
            return 'Webhook URL or secret is not configured';
        }
        $address = $this->urlGuard->resolvePublicAddress($url);
        if ($address === null) {
            return 'Webhook host is not a public address';
        }
        $parts = parse_url($url); // phpcs:ignore Magento2.Functions.DiscouragedFunction
        $port = (int)($parts['port'] ?? 443);
        $timestamp = gmdate('Y-m-d\TH:i:s\Z');
        $pinned = str_contains($address, ':') ? '[' . $address . ']' : $address;
        $curl = $this->curlFactory->create();
        $curl->setTimeout(10);
        $curl->setOptions([
            CURLOPT_PROXY => '',
            CURLOPT_NOPROXY => '*',
            CURLOPT_RESOLVE => [$parts['host'] . ':' . $port . ':' . $pinned],
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $curl->setHeaders([
            'Content-Type' => 'application/json',
            'Merchant-Signature' => $this->signer->sign($secret, $timestamp, $payload),
            'Timestamp' => $timestamp,
            'Request-Id' => bin2hex(random_bytes(8)),
        ]);
        try {
            $curl->post($url, $payload);
        } catch (\Throwable $throwable) {
            return 'Delivery failed: ' . get_class($throwable);
        }
        $status = (int)$curl->getStatus();

        return $status >= 200 && $status < 300 ? null : 'Receiver answered HTTP ' . $status;
    }
}
