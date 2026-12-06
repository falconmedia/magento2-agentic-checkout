<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Security;

/**
 * Remembers accepted signatures for a short window so a captured request cannot be sent again.
 */
class ReplayGuard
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
     * Registers a signature and returns false when it was already seen inside the window.
     *
     * @param int $clientId
     * @param string $signature
     * @param int $windowSeconds
     * @return bool
     */
    public function register(int $clientId, string $signature, int $windowSeconds): bool
    {
        $key = 'sig_' . hash('sha256', $clientId . '|' . $signature);

        return $this->store->hit($key, max(1, $windowSeconds))['hits'] === 1;
    }
}
