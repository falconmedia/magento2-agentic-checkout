<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Config\Backend;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

/**
 * Accepts an empty value or an absolute https URL.
 */
class HttpsUrl extends Value
{
    /**
     * @inheritdoc
     */
    public function beforeSave()
    {
        $value = trim((string)$this->getValue());
        if ($value !== '' && !$this->isValid($value)) {
            throw new LocalizedException(__('Enter an absolute https URL or leave the field empty.'));
        }
        $this->setValue($value);

        return parent::beforeSave();
    }

    /**
     * Returns whether the URL has the https scheme, a host and no credentials.
     *
     * @param string $value
     * @return bool
     */
    protected function isValid(string $value): bool
    {
        $parts = parse_url($value); // phpcs:ignore Magento2.Functions.DiscouragedFunction

        return $parts !== false && ($parts['scheme'] ?? '') === 'https' && !empty($parts['host'])
            && !isset($parts['user']) && !isset($parts['pass']);
    }
}
