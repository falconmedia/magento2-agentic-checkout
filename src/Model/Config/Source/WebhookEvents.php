<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Config\Source;

use FalconMedia\AgenticCheckout\Model\Webhook\Events;
use Magento\Framework\Data\OptionSourceInterface;

/**
 * Outbound webhook event options.
 */
class WebhookEvents implements OptionSourceInterface
{
    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => Events::ORDER_CREATE, 'label' => __('Order created')],
            ['value' => Events::ORDER_UPDATE, 'label' => __('Order updated')],
        ];
    }
}
