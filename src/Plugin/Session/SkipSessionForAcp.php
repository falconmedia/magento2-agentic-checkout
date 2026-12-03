<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Plugin\Session;

use FalconMedia\AgenticCheckout\Model\Http\AcpPathMatcher;
use Magento\Framework\Session\SessionStartChecker;

/**
 * Keeps ACP requests out of the frontend session, so API responses carry no session cookie.
 */
class SkipSessionForAcp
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
     * Refuses the session start for ACP requests.
     *
     * @param SessionStartChecker $subject
     * @param bool $result
     * @return bool
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterCheck(SessionStartChecker $subject, bool $result): bool
    {
        return $result && !$this->matcher->isAcpRequest();
    }
}
