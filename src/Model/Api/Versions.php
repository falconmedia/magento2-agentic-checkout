<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Api;

/**
 * API versions this module accepts in the API-Version header.
 */
class Versions
{
    public const SUPPORTED = ['2026-01-16'];

    /**
     * Is supported.
     *
     * @param string $version
     * @return bool
     */
    public function isSupported(string $version): bool
    {
        return in_array($version, self::SUPPORTED, true);
    }

    /**
     * Latest.
     *
     * @return string
     */
    public function latest(): string
    {
        return self::SUPPORTED[array_key_last(self::SUPPORTED)];
    }
}
