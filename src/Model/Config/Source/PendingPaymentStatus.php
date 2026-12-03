<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Config\Source;

use Magento\Sales\Model\Config\Source\Order\Status;
use Magento\Sales\Model\Order;

/**
 * Order statuses assigned to the pending payment state.
 */
class PendingPaymentStatus extends Status
{
    /**
     * @var string
     */
    protected $_stateStatuses = Order::STATE_PENDING_PAYMENT; // phpcs:ignore PSR2.Classes.PropertyDeclaration
}
