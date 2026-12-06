<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Security;

use FalconMedia\AgenticCheckout\Api\RateLimiterInterface;
use FalconMedia\AgenticCheckout\Model\Api\ApiException;

/**
 * Fixed one-minute window counter in the database, atomic across nodes and unaffected by cache flushes.
 */
class DatabaseRateLimiter implements RateLimiterInterface
{
    /**
     * Initializes dependencies.
     *
     * @param ThrottleStore $store
     */
    public function __construct(private readonly ThrottleStore $store)
    {
    }

    /**
     * @inheritdoc
     */
    public function consume(string $identity, int $limitPerMinute): void
    {
        if ($limitPerMinute <= 0) {
            return;
        }
        $now = time();
        $counter = $this->store->hit('rl_' . hash('sha256', $identity), 60, $now);
        if ($counter['hits'] > $limitPerMinute) {
            throw new ApiException(
                429,
                ApiException::TYPE_INVALID_REQUEST,
                'rate_limited',
                __('Too many requests')->render(),
                null,
                ['Retry-After' => (string)max(1, $counter['expires_at'] - $now)]
            );
        }
    }
}
