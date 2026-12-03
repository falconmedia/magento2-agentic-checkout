<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Payment;

use FalconMedia\AgenticCheckout\Api\PaymentHandlerInterface;

/**
 * Registry of payment handlers contributed through di.xml.
 */
class HandlerPool
{
    /**
     * Initializes dependencies.
     *
     * @param PaymentHandlerInterface[] $handlers
     */
    public function __construct(private readonly array $handlers = [])
    {
    }

    /**
     * Get available.
     *
     * @param int $storeId
     * @return PaymentHandlerInterface[] handlers that are available for the store view
     */
    public function getAvailable(int $storeId): array
    {
        return array_values(array_filter(
            $this->handlers,
            static fn (PaymentHandlerInterface $handler): bool => $handler->isAvailable($storeId)
        ));
    }

    /**
     * Returns the requested handler, or the only available one when no id was sent.
     *
     * @param string|null $handlerId
     * @param int $storeId
     * @return PaymentHandlerInterface|null
     */
    public function resolve(?string $handlerId, int $storeId): ?PaymentHandlerInterface
    {
        $available = $this->getAvailable($storeId);
        if ($handlerId === null) {
            return count($available) === 1 ? $available[0] : null;
        }
        foreach ($available as $handler) {
            if ($handler->getId() === $handlerId) {
                return $handler;
            }
        }

        return null;
    }
}
