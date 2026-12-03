<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Shipping\Model\Config\Source\Allmethods;

/**
 * Shipping method options, grouped by carrier, without the empty entry.
 */
class ShippingMethods implements OptionSourceInterface
{
    /**
     * Initializes dependencies.
     *
     * @param Allmethods $allMethods
     */
    public function __construct(private readonly Allmethods $allMethods)
    {
    }

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        $options = [];
        foreach ($this->allMethods->toOptionArray() as $group) {
            if (is_array($group['value'] ?? null) && $group['value'] !== []) {
                $options[] = $group;
            }
        }

        return $options;
    }
}
