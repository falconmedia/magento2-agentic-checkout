<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Api;

use Magento\Quote\Api\Data\CartInterface;

/**
 * Contract for a payment handler. Register an implementation in the pool through di.xml:
 *
 *   <type name="FalconMedia\AgenticCheckout\Model\Payment\HandlerPool">
 *       <arguments><argument name="handlers" xsi:type="array">
 *           <item name="my_handler" xsi:type="object">Vendor\Module\Model\MyHandler</item>
 *       </argument></arguments>
 *   </type>
 *
 * Credentials passed to placeOrder() must never be stored or logged.
 */
interface PaymentHandlerInterface
{
    /**
     * Stable handler id, matched against payment_data.handler_id of a complete request.
     *
     * @return string
     */
    public function getId(): string;

    /**
     * Whether the handler can take payment for the store view. Return false while it is not configured.
     *
     * @param int $storeId
     * @return bool
     */
    public function isAvailable(int $storeId): bool;

    /**
     * PaymentHandler object advertised in the session response (id, name, version, spec and so on).
     *
     * @param int $storeId
     * @return array<string, mixed>
     */
    public function describe(int $storeId): array;

    /**
     * Places the order for a ready quote and returns the order entity id.
     *
     * @param CartInterface $quote
     * @param array $paymentData
     * @param array|null $authenticationResult
     * @param int $storeId
     * @return int the entity id of the placed order
     */
    public function placeOrder(
        CartInterface $quote,
        array $paymentData,
        ?array $authenticationResult,
        int $storeId
    ): int;
}
