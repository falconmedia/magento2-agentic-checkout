<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Security;

use Magento\Framework\App\CacheInterface;

/**
 * Remembers accepted signatures for a short window so a captured request cannot be sent again.
 */
class ReplayGuard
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
     * Registers a signature and returns false when it was already seen inside the window.
     *
     * @param int $clientId
     * @param string $signature
     * @param int $windowSeconds
     * @return bool
     */
    public function register(int $clientId, string $signature, int $windowSeconds): bool
    {
        $key = 'fm_acp_sig_' . hash('sha256', $clientId . '|' . $signature);
        if ($this->cache->load($key) !== false) {
            return false;
        }
        $this->cache->save('1', $key, [], max(1, $windowSeconds));

        return true;
    }
}
