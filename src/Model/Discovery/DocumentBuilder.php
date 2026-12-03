<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Discovery;

use FalconMedia\AgenticCheckout\Model\Api\Versions;
use FalconMedia\AgenticCheckout\Model\Config;
use FalconMedia\AgenticCheckout\Model\Payment\HandlerPool;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Builds the /.well-known/acp.json document for a store view without exposing credentials or merchant ids.
 */
class DocumentBuilder
{
    /**
     * Initializes dependencies.
     *
     * @param Config $config
     * @param Versions $versions
     * @param HandlerPool $handlerPool
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        private readonly Config $config,
        private readonly Versions $versions,
        private readonly HandlerPool $handlerPool,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * Build.
     *
     * @param int $storeId
     * @return array<string, mixed>
     */
    public function build(int $storeId): array
    {
        $store = $this->storeManager->getStore($storeId);
        $currencies = [$store->getBaseCurrencyCode()];
        $extensions = [['name' => 'fulfillment']];
        foreach ($this->handlerPool->getAvailable($storeId) as $handler) {
            $extensions[] = ['name' => 'payment_handler.' . $handler->getId()];
        }

        return [
            'protocol' => [
                'name' => 'acp',
                'version' => $this->versions->latest(),
                'supported_versions' => Versions::SUPPORTED,
            ],
            'api_base_url' => rtrim($store->getBaseUrl(UrlInterface::URL_TYPE_WEB), '/')
                . $this->config->getBasePath($storeId),
            'transports' => ['rest'],
            'capabilities' => [
                'services' => ['checkout'],
                'extensions' => $extensions,
                'supported_currencies' => array_values($currencies),
                'supported_locales' => [str_replace('_', '-', (string)$store->getConfig('general/locale/code'))],
            ],
        ];
    }
}
