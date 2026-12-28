<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Test\Unit\Model\Session;

use FalconMedia\AgenticCheckout\Model\Session\SessionRepository;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\Framework\DB\Select;
use Magento\Framework\DB\Select\SelectRenderer;
use PHPUnit\Framework\TestCase;

class SessionRepositoryTest extends TestCase
{
    /** @var string[] */
    private array $lookups = [];

    public function testOrderIdsOfEveryClient(): void
    {
        $select = $this->repository()->selectOrderIds();

        $this->assertSame([['falconmedia_agentic_session', 'order_id', null]], $select->getPart(Select::COLUMNS));
        $this->assertSame(['(order_id IS NOT NULL)'], $select->getPart(Select::WHERE));
    }

    public function testOrderIdsOfGivenClients(): void
    {
        $this->assertSame(
            ['(order_id IS NOT NULL)', 'AND (client_id IN (3,4))'],
            $this->repository()->selectOrderIds([3, 4])->getPart(Select::WHERE)
        );
    }

    public function testNoClientsMatchesNothing(): void
    {
        $this->assertSame(
            ['(order_id IS NOT NULL)', 'AND (client_id IN (0))'],
            $this->repository()->selectOrderIds([])->getPart(Select::WHERE)
        );
    }

    public function testClientLookupRunsInBatchesAndKeepsOrderIds(): void
    {
        $result = $this->repository([[5 => '1'], [1001 => '2']])->getClientIdsByOrderIds(range(1, 1001));

        $this->assertSame([5 => '1', 1001 => '2'], $result);
        $this->assertCount(2, $this->lookups);
        $this->assertSame('(order_id IN (1001))', $this->lookups[1]);
    }

    public function testEmptyLookupRunsNoQuery(): void
    {
        $this->assertSame([], $this->repository()->getClientIdsByOrderIds([]));
        $this->assertSame([], $this->lookups);
    }

    private function repository(array $pairs = []): SessionRepository
    {
        $connection = $this->createMock(Mysql::class);
        $connection->method('select')->willReturnCallback(
            fn (): Select => new Select($connection, $this->createMock(SelectRenderer::class))
        );
        $connection->method('quoteInto')->willReturnCallback(
            fn (string $text, mixed $value): string => str_replace('?', implode(',', (array)$value), $text)
        );
        $connection->method('fetchPairs')->willReturnCallback(function (Select $select) use (&$pairs): array {
            $this->lookups[] = $select->getPart(Select::WHERE)[0];

            return array_shift($pairs);
        });
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        return new SessionRepository($resource);
    }
}
