<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Api;

use Magento\Sales\Api\Data\OrderInterface;

/**
 * Supplies the page where the buyer pays an order placed through the hosted payment handler.
 *
 * A payment integration registers one provider per payment method code in di.xml:
 *
 *   <type name="FalconMedia\AgenticCheckout\Model\Payment\PayUrlProviderPool">
 *       <arguments>
 *           <argument name="providers" xsi:type="array">
 *               <item name="payment_method_code" xsi:type="object">Vendor\Module\Model\PayUrl</item>
 *           </argument>
 *       </arguments>
 *   </type>
 *
 * Only registered payment methods can be selected in the admin for hosted payment.
 *
 * @api
 */
interface PayUrlProviderInterface
{
    /**
     * Returns an absolute https URL where the buyer can pay the order.
     *
     * @param OrderInterface $order
     * @return string
     */
    public function getPayUrl(OrderInterface $order): string;
}
