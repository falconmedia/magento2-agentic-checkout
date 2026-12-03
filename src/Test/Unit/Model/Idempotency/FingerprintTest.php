<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Test\Unit\Model\Idempotency;

use FalconMedia\AgenticCheckout\Model\Http\CanonicalJson;
use FalconMedia\AgenticCheckout\Model\Idempotency\Fingerprint;
use PHPUnit\Framework\TestCase;

class FingerprintTest extends TestCase
{
    /**
     * @var Fingerprint $fingerprint
     */
    private Fingerprint $fingerprint;

    protected function setUp(): void
    {
        $this->fingerprint = new Fingerprint(new CanonicalJson());
    }

    public function testKeyOrderAndWhitespaceDoNotChangeTheFingerprint(): void
    {
        $this->assertSame(
            $this->fingerprint->fromBody('{"a":1,"b":{"c":2,"d":3}}'),
            $this->fingerprint->fromBody(" {\n \"b\": {\"d\":3, \"c\":2}, \"a\": 1 } ")
        );
    }

    public function testNullAndAbsentKeysDiffer(): void
    {
        $this->assertNotSame(
            $this->fingerprint->fromBody('{"a":1,"b":null}'),
            $this->fingerprint->fromBody('{"a":1}')
        );
    }

    public function testArrayOrderMatters(): void
    {
        $this->assertNotSame(
            $this->fingerprint->fromBody('{"items":[1,2]}'),
            $this->fingerprint->fromBody('{"items":[2,1]}')
        );
    }

    public function testDifferentValuesDiffer(): void
    {
        $this->assertNotSame(
            $this->fingerprint->fromBody('{"qty":1}'),
            $this->fingerprint->fromBody('{"qty":2}')
        );
    }

    public function testEmptyBodyEqualsEmptyObject(): void
    {
        $this->assertSame($this->fingerprint->fromBody(''), $this->fingerprint->fromBody('{}'));
    }

    public function testInvalidJsonThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->fingerprint->fromBody('{nope');
    }

    public function testScopeHashDependsOnClientPathAndKey(): void
    {
        $base = $this->fingerprint->scopeHash(1, '/checkout_sessions', 'k1');
        $this->assertSame($base, $this->fingerprint->scopeHash(1, '/checkout_sessions', 'k1'));
        $this->assertNotSame($base, $this->fingerprint->scopeHash(2, '/checkout_sessions', 'k1'));
        $this->assertNotSame($base, $this->fingerprint->scopeHash(1, '/checkout_sessions/x', 'k1'));
        $this->assertNotSame($base, $this->fingerprint->scopeHash(1, '/checkout_sessions', 'k2'));
        $this->assertSame(64, strlen($base));
    }
}
