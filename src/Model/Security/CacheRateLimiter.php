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
use Magento\Framework\App\CacheInterface;

/**
 * Fixed one-minute window counter in the Magento cache. Counting is not atomic, so it is a safety net, not a quota.
 */
class CacheRateLimiter implements RateLimiterInterface
{
    /**
     * Initializes dependencies.
     *
     * @param CacheInterface $cache
     */
    public function __construct(private readonly CacheInterface $cache)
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
        $window = intdiv(time(), 60);
        $key = 'fm_acp_rl_' . hash('sha256', $identity) . '_' . $window;
        $count = (int)$this->cache->load($key) + 1;
        $this->cache->save((string)$count, $key, [], 120);
        if ($count > $limitPerMinute) {
            throw new ApiException(
                429,
                ApiException::TYPE_INVALID_REQUEST,
                'rate_limited',
                __('Too many requests')->render(),
                null,
                ['Retry-After' => (string)(60 - (time() % 60))]
            );
        }
    }
}
