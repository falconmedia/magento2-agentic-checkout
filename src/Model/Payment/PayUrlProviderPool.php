<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Payment;

use FalconMedia\AgenticCheckout\Api\PayUrlProviderInterface;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;

/**
 * Pay URL providers keyed by payment method code.
 */
class PayUrlProviderPool
{
    /**
     * Initializes dependencies.
     *
     * @param LoggerInterface $logger
     * @param PayUrlProviderInterface[] $providers
     */
    public function __construct(private readonly LoggerInterface $logger, private readonly array $providers = [])
    {
    }

    /**
     * Whether a provider exists for the payment method.
     *
     * @param string $methodCode
     * @return bool
     */
    public function has(string $methodCode): bool
    {
        return $methodCode !== '' && isset($this->providers[$methodCode]);
    }

    /**
     * Returns the provider for the payment method, if any.
     *
     * @param string $methodCode
     * @return PayUrlProviderInterface|null
     */
    public function get(string $methodCode): ?PayUrlProviderInterface
    {
        return $this->has($methodCode) ? $this->providers[$methodCode] : null;
    }

    /**
     * Returns the pay URL of the order, or the store home page when no provider applies or it fails.
     *
     * Never throws, because it runs inside order saves.
     *
     * @param Order $order
     * @return string
     */
    public function resolveUrl(Order $order): string
    {
        $fallback = (string)$order->getStore()->getBaseUrl();
        $provider = $this->get((string)$order->getPayment()->getMethod());
        if ($provider === null) {
            return $fallback;
        }
        try {
            $url = $provider->getPayUrl($order);
        } catch (\Throwable $throwable) {
            $this->logger->error(
                'Agentic checkout pay URL provider failed',
                ['class' => get_class($throwable), 'order_id' => (int)$order->getId()]
            );

            return $fallback;
        }

        return $url !== '' ? $url : $fallback;
    }

    /**
     * Returns the payment method codes that have a provider.
     *
     * @return string[]
     */
    public function getMethodCodes(): array
    {
        return array_map('strval', array_keys($this->providers));
    }
}
