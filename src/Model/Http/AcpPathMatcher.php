<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Http;

use FalconMedia\AgenticCheckout\Model\Config;
use FalconMedia\AgenticCheckout\Router\AcpRouter;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Tells whether a request targets the ACP API or the discovery document of the current store.
 */
class AcpPathMatcher
{
    /**
     * Initializes dependencies.
     *
     * @param Config $config
     * @param StoreManagerInterface $storeManager
     * @param HttpRequest $request
     */
    public function __construct(
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly HttpRequest $request
    ) {
    }

    /**
     * Whether the current request is an ACP request.
     *
     * @return bool
     */
    public function isAcpRequest(): bool
    {
        $storeId = (int)$this->storeManager->getStore()->getId();
        if (!$this->config->isEnabled($storeId)) {
            return false;
        }
        $path = '/' . trim((string)$this->request->getPathInfo(), '/');
        if ($path === AcpRouter::DISCOVERY_PATH) {
            return true;
        }

        return str_starts_with($path . '/', $this->config->getBasePath($storeId) . '/');
    }
}
