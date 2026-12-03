<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

/** @var \Composer\Autoload\ClassLoader $autoloader */
$autoloader = require getenv('MAGENTO_VENDOR_AUTOLOAD') ?: __DIR__ . '/../../../../../vendor/autoload.php';

$autoloader->addPsr4('FalconMedia\\AgenticCheckout\\', __DIR__ . '/../', true);

// Generated factories do not exist without a compiled Magento; load a stand-in so they can be mocked.
if (!class_exists(\Magento\Quote\Api\Data\PaymentInterfaceFactory::class)) {
    require_once __DIR__ . '/Stub/PaymentInterfaceFactory.php';
}
