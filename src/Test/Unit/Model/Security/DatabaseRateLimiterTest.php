<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Test\Unit\Model\Security;

use FalconMedia\AgenticCheckout\Model\Api\ApiException;
use FalconMedia\AgenticCheckout\Model\Security\DatabaseRateLimiter;
use FalconMedia\AgenticCheckout\Model\Security\ThrottleStore;
use PHPUnit\Framework\TestCase;

class DatabaseRateLimiterTest extends TestCase
{
    public function testRequestsAboveTheLimitAreRejected(): void
    {
        $store = $this->createMock(ThrottleStore::class);
        $store->method('hit')->willReturnOnConsecutiveCalls(
            ['hits' => 1, 'expires_at' => time() + 30],
            ['hits' => 2, 'expires_at' => time() + 30],
            ['hits' => 3, 'expires_at' => time() + 30]
        );
        $limiter = new DatabaseRateLimiter($store);

        $limiter->consume('client_1', 2);
        $limiter->consume('client_1', 2);
        try {
            $limiter->consume('client_1', 2);
            $this->fail('The third request must be rejected.');
        } catch (ApiException $exception) {
            $this->assertSame(429, $exception->getHttpStatus());
            $this->assertArrayHasKey('Retry-After', $exception->getHeaders());
        }
    }

    public function testZeroDisablesTheLimit(): void
    {
        $store = $this->createMock(ThrottleStore::class);
        $store->expects($this->never())->method('hit');

        (new DatabaseRateLimiter($store))->consume('client_1', 0);
    }
}
