<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Test\Unit\Model\Http;

use FalconMedia\AgenticCheckout\Model\Http\CanonicalJson;
use PHPUnit\Framework\TestCase;

class CanonicalJsonTest extends TestCase
{
    public function testSortsObjectKeysRecursivelyAndKeepsListOrder(): void
    {
        $this->assertSame(
            '{"a":[3,1,{"x":1,"y":2}],"b":"c"}',
            (new CanonicalJson())->fromRaw('{"b":"c","a":[3,1,{"y":2,"x":1}]}')
        );
    }

    public function testRejectsInvalidJson(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new CanonicalJson())->fromRaw('[1,');
    }
}
