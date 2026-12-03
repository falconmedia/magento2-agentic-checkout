<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Test\Unit\Model\Security;

use FalconMedia\AgenticCheckout\Model\Security\ReplayGuard;
use Magento\Framework\App\CacheInterface;
use PHPUnit\Framework\TestCase;

class ReplayGuardTest extends TestCase
{
    public function testSecondUseOfASignatureIsRejected(): void
    {
        $store = [];
        $cache = $this->createMock(CacheInterface::class);
        $cache->method('load')->willReturnCallback(static function (string $key) use (&$store) {
            return $store[$key] ?? false;
        });
        $cache->method('save')->willReturnCallback(
            static function (string $data, string $key) use (&$store): bool {
                $store[$key] = $data;

                return true;
            }
        );
        $guard = new ReplayGuard($cache);

        $this->assertTrue($guard->register(1, 'sig', 600));
        $this->assertFalse($guard->register(1, 'sig', 600));
        $this->assertTrue($guard->register(2, 'sig', 600));
        $this->assertTrue($guard->register(1, 'other', 600));
    }
}
