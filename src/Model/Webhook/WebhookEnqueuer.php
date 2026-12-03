<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Webhook;

use FalconMedia\AgenticCheckout\Model\Config;
use FalconMedia\AgenticCheckout\Model\Money;
use FalconMedia\AgenticCheckout\Model\Payment\PayUrlProviderPool;
use Magento\Sales\Model\Order;

/**
 * Queues an ACP order event for an order that belongs to a checkout session.
 */
class WebhookEnqueuer
{
    /**
     * Initializes dependencies.
     *
     * @param Config $config
     * @param OutboxRepository $outbox
     * @param OrderStatusMapper $statusMapper
     * @param PayUrlProviderPool $payUrls
     * @param Money $money
     */
    public function __construct(
        private readonly Config $config,
        private readonly OutboxRepository $outbox,
        private readonly OrderStatusMapper $statusMapper,
        private readonly PayUrlProviderPool $payUrls,
        private readonly Money $money
    ) {
    }

    /**
     * Enqueue.
     *
     * @param string $event
     * @param array $sessionRow
     * @param Order $order
     */
    public function enqueue(string $event, array $sessionRow, Order $order): void
    {
        $storeId = (int)$sessionRow['store_id'];
        if ($this->config->getWebhookUrl($storeId) === '' || !$this->config->isWebhookEventEnabled($event, $storeId)) {
            return;
        }
        $payload = [
            'type' => $event,
            'data' => [
                'type' => 'order',
                'checkout_session_id' => (string)$sessionRow['public_id'],
                'permalink_url' => $this->payUrls->resolveUrl($order),
                'status' => $this->statusMapper->map(
                    (string)$order->getState(),
                    (bool)$order->hasShipments()
                ),
                'refunds' => $this->refunds($order),
            ],
        ];
        $this->outbox->enqueue(
            $storeId,
            (int)$order->getEntityId(),
            $event,
            (string)json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
    }

    /**
     * Refunds.
     *
     * @param Order $order
     * @return array<int, array{type: string, amount: int}>
     */
    private function refunds(Order $order): array
    {
        $minor = $this->money->toMinorUnits(
            (float)$order->getBaseTotalRefunded(),
            (string)$order->getBaseCurrencyCode()
        );

        return $minor > 0 ? [['type' => 'original_payment', 'amount' => $minor]] : [];
    }
}
