<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Test\Unit\Model\Request;

use FalconMedia\AgenticCheckout\Model\Request\RequestValidator;
use PHPUnit\Framework\TestCase;

class RequestValidatorTest extends TestCase
{
    public function testNullBuyerAndFulfillmentDetailsClearOnUpdate(): void
    {
        $out = (new RequestValidator())->validateUpdate(['buyer' => null, 'fulfillment_details' => null]);

        $this->assertArrayHasKey('buyer', $out);
        $this->assertNull($out['buyer']);
        $this->assertArrayHasKey('fulfillment_details', $out);
        $this->assertNull($out['fulfillment_details']);
    }

    public function testAbsentKeysStayAbsent(): void
    {
        $out = (new RequestValidator())->validateUpdate([]);

        $this->assertArrayNotHasKey('buyer', $out);
        $this->assertArrayNotHasKey('fulfillment_details', $out);
    }
}
