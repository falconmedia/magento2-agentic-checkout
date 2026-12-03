<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Config\Source;

use FalconMedia\AgenticCheckout\Model\Payment\PayUrlProviderPool;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Data\OptionSourceInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Payment methods that have a pay URL provider, with an empty entry that keeps completion disabled.
 */
class PaymentMethods implements OptionSourceInterface
{
    /**
     * Initializes dependencies.
     *
     * @param PayUrlProviderPool $pool
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        private readonly PayUrlProviderPool $pool,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        $options = [['value' => '', 'label' => __('-- Disabled --')]];
        foreach ($this->pool->getMethodCodes() as $code) {
            $title = (string)$this->scopeConfig->getValue('payment/' . $code . '/title', ScopeInterface::SCOPE_STORE);
            $options[] = ['value' => $code, 'label' => $title !== '' ? $title : $code];
        }

        return $options;
    }
}
