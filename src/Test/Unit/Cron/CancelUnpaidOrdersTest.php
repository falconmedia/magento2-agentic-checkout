<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Test\Unit\Cron;

use FalconMedia\AgenticCheckout\Cron\CancelUnpaidOrders;
use FalconMedia\AgenticCheckout\Model\Config;
use FalconMedia\AgenticCheckout\Model\Session\SessionRepository;
use Magento\Sales\Api\OrderManagementInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class CancelUnpaidOrdersTest extends TestCase
{
    private const NOW = 1800000000;

    public function testCancelsOnlyOrdersOlderThanTheLifetime(): void
    {
        $old = $this->row(1, 10, 'mollie_methods_ideal', self::NOW - 481 * 60);
        $fresh = $this->row(2, 11, 'mollie_methods_ideal', self::NOW - 60 * 60);
        $canceled = [];

        $this->cron([[$old, $fresh]], 480, 0, $canceled)->execute(self::NOW);

        $this->assertSame([10], $canceled);
    }

    public function testSkipsBankTransferMethods(): void
    {
        $row = $this->row(1, 10, 'mollie_methods_banktransfer', self::NOW - 99999 * 60);
        $canceled = [];

        $this->cron([[$row]], 480, 0, $canceled)->execute(self::NOW);

        $this->assertSame([], $canceled);
    }

    public function testSkipsWhenLifetimeReachesTheDueDate(): void
    {
        $row = $this->row(1, 10, 'mollie_methods_klarnapaylater', self::NOW - 99999 * 60);
        $canceled = [];

        $this->cron([[$row]], 480, 480, $canceled)->execute(self::NOW);

        $this->assertSame([], $canceled);
    }

    public function testDisabledWhenLifetimeIsZero(): void
    {
        $row = $this->row(1, 10, 'mollie_methods_ideal', self::NOW - 99999 * 60);
        $canceled = [];

        $this->cron([[$row]], 0, 0, $canceled)->execute(self::NOW);

        $this->assertSame([], $canceled);
    }

    public function testFailureIsLoggedAndTheNextOrderStillRuns(): void
    {
        $rows = [
            $this->row(1, 10, 'mollie_methods_ideal', self::NOW - 999 * 60),
            $this->row(2, 11, 'mollie_methods_ideal', self::NOW - 999 * 60),
        ];
        $canceled = [];

        $this->cron([$rows], 480, 0, $canceled, 10)->execute(self::NOW);

        $this->assertSame([11], $canceled);
    }

    private function row(int $id, int $orderId, string $method, int $createdAt): array
    {
        return [
            'entity_id' => $id,
            'order_id' => $orderId,
            'store_id' => 1,
            'method' => $method,
            'created_at' => gmdate('Y-m-d H:i:s', $createdAt),
        ];
    }

    private function cron(
        array $batches,
        int $lifetime,
        int $due,
        array &$canceled,
        ?int $failId = null
    ): CancelUnpaidOrders {
        $sessions = $this->createMock(SessionRepository::class);
        $sessions->method('findOpenOrders')->willReturnOnConsecutiveCalls(...array_merge($batches, [[]]));
        $config = $this->createMock(Config::class);
        $config->method('getUnpaidOrderLifetimeMinutes')->willReturn($lifetime);
        $config->method('getPaymentDueMinutes')->willReturn($due);
        $management = $this->createMock(OrderManagementInterface::class);
        $management->method('cancel')->willReturnCallback(
            function (int $id) use (&$canceled, $failId): bool {
                if ($id === $failId) {
                    throw new \RuntimeException('boom');
                }
                $canceled[] = $id;

                return true;
            }
        );
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($failId === null ? $this->never() : $this->once())->method('warning');

        return new CancelUnpaidOrders($sessions, $config, $management, $logger);
    }
}
