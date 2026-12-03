<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Observer;

use FalconMedia\AgenticCheckout\Model\Session\SessionRepository;
use FalconMedia\AgenticCheckout\Model\Webhook\Events;
use FalconMedia\AgenticCheckout\Model\Webhook\WebhookEnqueuer;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order;

/**
 * Queues an order_update webhook when the order of a checkout session changes state or status.
 */
class OrderStatusObserver implements ObserverInterface
{
    /**
     * Initializes dependencies.
     *
     * @param SessionRepository $sessions
     * @param WebhookEnqueuer $enqueuer
     */
    public function __construct(
        private readonly SessionRepository $sessions,
        private readonly WebhookEnqueuer $enqueuer
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(Observer $observer): void
    {
        /** @var Order|null $order */
        $order = $observer->getEvent()->getData('order');
        if (!$order instanceof Order || !$order->getId() || $order->isObjectNew()) {
            return;
        }
        $changed = $order->getOrigData('status') !== $order->getStatus()
            || $order->getOrigData('state') !== $order->getState()
            || (float)$order->getOrigData('total_refunded') !== (float)$order->getTotalRefunded();
        if (!$changed) {
            return;
        }
        $session = $this->sessions->findByOrderId((int)$order->getId());
        if ($session !== null) {
            $this->enqueuer->enqueue(Events::ORDER_UPDATE, $session, $order);
        }
    }
}
