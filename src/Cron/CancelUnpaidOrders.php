<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Cron;

use FalconMedia\AgenticCheckout\Model\Config;
use FalconMedia\AgenticCheckout\Model\Session\SessionRepository;
use Magento\Sales\Api\OrderManagementInterface;
use Psr\Log\LoggerInterface;

/**
 * Cancels orders of checkout sessions that stay unpaid past the configured lifetime. Orders are canceled one by one
 * through the order management API, so every save fires the usual events and updates updated_at.
 */
class CancelUnpaidOrders
{
    private const BATCH = 100;
    private const MAX_BATCHES = 20;
    private const SKIPPED_METHODS = ['banktransfer', 'mollie_methods_banktransfer'];

    /**
     * Initializes dependencies.
     *
     * @param SessionRepository $sessions
     * @param Config $config
     * @param OrderManagementInterface $orderManagement
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly SessionRepository $sessions,
        private readonly Config $config,
        private readonly OrderManagementInterface $orderManagement,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Execute.
     *
     * @param int|null $now
     */
    public function execute(?int $now = null): void
    {
        $now ??= time();
        $afterId = 0;
        for ($batch = 0; $batch < self::MAX_BATCHES; $batch++) {
            $rows = $this->sessions->findOpenOrders(self::BATCH, $afterId);
            if ($rows === []) {
                return;
            }
            foreach ($rows as $row) {
                $afterId = max($afterId, (int)$row['entity_id']);
                if ($this->isDue($row, $now)) {
                    $this->cancel((int)$row['order_id']);
                }
            }
        }
    }

    /**
     * Whether the order outlived the store lifetime and is not left to the payment provider.
     *
     * @param array $row
     * @param int $now
     * @return bool
     */
    private function isDue(array $row, int $now): bool
    {
        $storeId = (int)$row['store_id'];
        $lifetime = $this->config->getUnpaidOrderLifetimeMinutes($storeId);
        $method = (string)$row['method'];
        if ($lifetime === 0 || in_array($method, self::SKIPPED_METHODS, true)) {
            return false;
        }
        $due = $this->config->getPaymentDueMinutes($method, $storeId);
        if ($due > 0 && $lifetime >= $due) {
            return false;
        }

        return strtotime((string)$row['created_at'] . ' UTC') <= $now - $lifetime * 60;
    }

    /**
     * Cancels one order; a failure is logged and the next order is still processed.
     *
     * @param int $orderId
     */
    private function cancel(int $orderId): void
    {
        try {
            $this->orderManagement->cancel($orderId);
        } catch (\Throwable $throwable) {
            $this->logger->warning(
                'Agentic checkout could not cancel an unpaid order',
                ['class' => get_class($throwable), 'order_id' => $orderId]
            );
        }
    }
}
