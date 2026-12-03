<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Idempotency;

use FalconMedia\AgenticCheckout\Model\Http\CanonicalJson;

/**
 * SHA-256 fingerprint of the semantic JSON body, used to detect a reused Idempotency-Key with another payload.
 */
class Fingerprint
{
    /**
     * Initializes dependencies.
     *
     * @param CanonicalJson $canonicalJson
     */
    public function __construct(private readonly CanonicalJson $canonicalJson)
    {
    }

    /**
     * An empty body counts as an empty object. Null and absent keys stay distinct.
     *
     * @param string $rawBody
     * @return string
     */
    public function fromBody(string $rawBody): string
    {
        $canonical = trim($rawBody) === '' ? '{}' : $this->canonicalJson->fromRaw($rawBody);

        return hash('sha256', $canonical);
    }

    /**
     * Returns the idempotency scope hash for authenticated client, endpoint path and key.
     *
     * @param int $clientId
     * @param string $path
     * @param string $key
     * @return string
     */
    public function scopeHash(int $clientId, string $path, string $key): string
    {
        return hash('sha256', $clientId . "\n" . $path . "\n" . $key);
    }
}
