<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Router;

use FalconMedia\AgenticCheckout\Controller\Api\Dispatch;
use FalconMedia\AgenticCheckout\Model\Config;
use Magento\Framework\App\ActionFactory;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\RouterInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Claims requests below the configured API base path and the discovery path before the standard router runs.
 */
class AcpRouter implements RouterInterface
{
    public const DISCOVERY_PATH = '/.well-known/acp.json';
    public const PARAM_ROUTE = 'acp_route';
    public const PARAM_PATH = 'acp_path';

    /**
     * Initializes dependencies.
     *
     * @param ActionFactory $actionFactory
     * @param Config $config
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        private readonly ActionFactory $actionFactory,
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @inheritdoc
     */
    public function match(RequestInterface $request): ?ActionInterface
    {
        $path = '/' . trim((string)$request->getPathInfo(), '/');
        $storeId = (int)$this->storeManager->getStore()->getId();
        if ($path === self::DISCOVERY_PATH) {
            if (!$this->config->isEnabled($storeId) || !$this->config->isDiscoveryEnabled($storeId)) {
                return null;
            }
            $request->setParam(self::PARAM_ROUTE, 'discovery');
        } else {
            $base = $this->config->getBasePath($storeId);
            if (!$this->config->isEnabled($storeId) || !str_starts_with($path . '/', $base . '/')) {
                return null;
            }
            $request->setParam(self::PARAM_ROUTE, 'api');
            $request->setParam(self::PARAM_PATH, substr($path, strlen($base)) ?: '/');
        }
        $request->setModuleName('falconmedia_agentic')->setControllerName('api')->setActionName('dispatch');

        return $this->actionFactory->create(Dispatch::class);
    }
}
