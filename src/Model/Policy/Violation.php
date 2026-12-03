<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Policy;

/**
 * A cart rule failure expressed as a message key plus parameters, translated by the presenter.
 */
class Violation
{
    /**
     * Initializes dependencies.
     *
     * @param string $messageCode
     * @param string $key
     * @param array $params
     * @param string|null $param
     */
    public function __construct(
        public readonly string $messageCode,
        public readonly string $key,
        public readonly array $params = [],
        public readonly ?string $param = null
    ) {
    }
}
