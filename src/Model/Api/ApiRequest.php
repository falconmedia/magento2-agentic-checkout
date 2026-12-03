<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Api;

/**
 * Transport-neutral view of an incoming API request.
 */
class ApiRequest
{
    /**
     * Initializes dependencies.
     *
     * @param string $method
     * @param string $path
     * @param array $headers
     * @param string $body
     * @param string $remoteAddress
     * @param int $storeId
     * @param bool $secure
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $headers,
        public readonly string $body,
        public readonly string $remoteAddress,
        public readonly int $storeId,
        public readonly bool $secure
    ) {
    }

    /**
     * Header.
     *
     * @param string $name
     * @return string
     */
    public function header(string $name): string
    {
        return trim($this->headers[strtolower($name)] ?? '');
    }
}
