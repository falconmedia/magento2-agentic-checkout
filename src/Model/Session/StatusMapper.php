<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Session;

/**
 * Maps the stored session state and cart readiness to the ACP session status.
 */
class StatusMapper
{
    public const STATE_OPEN = 'open';
    public const STATE_IN_PROGRESS = 'in_progress';
    public const STATE_UPDATING = 'updating';
    public const STATE_COMPLETED = 'completed';
    public const STATE_CANCELED = 'canceled';

    public const STATUS_NOT_READY = 'not_ready_for_payment';
    public const STATUS_READY = 'ready_for_payment';

    /**
     * Terminal and in-progress states win. An open session is ready only when nothing is missing or blocking.
     *
     * @param string $storedState
     * @param bool $hasItems
     * @param bool $hasBlockingMessages
     * @param bool $hasShippingAddress
     * @param bool $needsShipping
     * @param bool $hasSelectedFulfillment
     * @return string
     */
    public function map(
        string $storedState,
        bool $hasItems,
        bool $hasBlockingMessages,
        bool $hasShippingAddress,
        bool $needsShipping,
        bool $hasSelectedFulfillment
    ): string {
        if (in_array($storedState, [self::STATE_COMPLETED, self::STATE_CANCELED, self::STATE_IN_PROGRESS], true)) {
            return $storedState;
        }
        if ($storedState === self::STATE_UPDATING) {
            return self::STATE_IN_PROGRESS;
        }
        $ready = $hasItems && !$hasBlockingMessages
            && (!$needsShipping || ($hasShippingAddress && $hasSelectedFulfillment));

        return $ready ? self::STATUS_READY : self::STATUS_NOT_READY;
    }
}
