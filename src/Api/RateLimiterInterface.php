<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Api;

use FalconMedia\AgenticCheckout\Model\Api\ApiException;

/**
 * Counts a request against an identity. Replace through di.xml to use a shared store or an edge limiter.
 */
interface RateLimiterInterface
{
    /**
     * Consume.
     *
     * @param string $identity opaque identity such as "client_3"
     * @param int $limitPerMinute 0 disables the limit
     */
    public function consume(string $identity, int $limitPerMinute): void;
}
