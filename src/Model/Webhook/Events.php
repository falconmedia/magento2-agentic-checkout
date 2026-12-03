<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Webhook;

/**
 * Outbound webhook event names defined by the ACP webhook specification.
 */
class Events
{
    public const ORDER_CREATE = 'order_create';
    public const ORDER_UPDATE = 'order_update';
}
