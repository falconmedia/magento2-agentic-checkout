<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Plugin\PageCache;

use FalconMedia\AgenticCheckout\Model\Http\AcpPathMatcher;
use Magento\Framework\App\PageCache\Version;

/**
 * Stops the private content version cookie from being set on ACP responses.
 */
class SkipVersionCookieForAcp
{
    /**
     * Initializes dependencies.
     *
     * @param AcpPathMatcher $matcher
     */
    public function __construct(private readonly AcpPathMatcher $matcher)
    {
    }

    /**
     * Skips the version cookie handling for ACP requests.
     *
     * @param Version $subject
     * @param callable $proceed
     * @return void
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundProcess(Version $subject, callable $proceed): void
    {
        if ($this->matcher->isAcpRequest()) {
            return;
        }
        $proceed();
    }
}
