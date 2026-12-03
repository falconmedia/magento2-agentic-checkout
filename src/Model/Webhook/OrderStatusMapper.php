<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Webhook;

/**
 * Maps a Magento order state to the order status values of the ACP webhook specification.
 */
class OrderStatusMapper
{
    /**
     * Map.
     *
     * @param string $state
     * @param bool $hasShipment
     * @return string
     */
    public function map(string $state, bool $hasShipment): string
    {
        return match ($state) {
            'payment_review', 'holded' => 'manual_review',
            'processing' => $hasShipment ? 'shipped' : 'confirmed',
            'complete' => 'fulfilled',
            'canceled', 'closed' => 'canceled',
            default => 'created',
        };
    }
}
