<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Test\Unit\Model\Security;

use FalconMedia\AgenticCheckout\Model\Security\ReplayGuard;
use FalconMedia\AgenticCheckout\Model\Security\ThrottleStore;
use PHPUnit\Framework\TestCase;

class ReplayGuardTest extends TestCase
{
    public function testSecondUseOfASignatureIsRejected(): void
    {
        $hits = [];
        $store = $this->createMock(ThrottleStore::class);
        $store->method('hit')->willReturnCallback(static function (string $key) use (&$hits): array {
            $hits[$key] = ($hits[$key] ?? 0) + 1;

            return ['hits' => $hits[$key], 'expires_at' => 0];
        });
        $guard = new ReplayGuard($store);

        $this->assertTrue($guard->register(1, 'sig', 600));
        $this->assertFalse($guard->register(1, 'sig', 600));
        $this->assertTrue($guard->register(2, 'sig', 600));
        $this->assertTrue($guard->register(1, 'other', 600));
    }
}
