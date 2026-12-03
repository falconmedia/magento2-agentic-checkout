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
 * Normalizes the API base path and rejects characters outside a safe URL path set.
 */
class BasePath extends Value
{
    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function beforeSave()
    {
        $value = '/' . trim((string)$this->getValue(), '/');
        if (!preg_match('#^/[A-Za-z0-9_\-]+(/[A-Za-z0-9_\-]+)*$#', $value)) {
            throw new LocalizedException(
                __('The base path may only contain letters, digits, hyphens, underscores and slashes.')
            );
        }
        $this->setValue($value);

        return parent::beforeSave();
    }
}
