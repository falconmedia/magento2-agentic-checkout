<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Test\Unit\Model\Idempotency;

use FalconMedia\AgenticCheckout\Model\Idempotency\IdempotencyStore;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use PHPUnit\Framework\TestCase;

class IdempotencyStoreTest extends TestCase
{
    public function testCompleteUpdatesTheReservedRowById(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->expects($this->once())
            ->method('update')
            ->with(
                'tbl_idem',
                [
                    'state' => 'done',
                    'response_status' => 201,
                    'response_body' => '{"a":1}',
                    'response_headers' => '{"Retry-After":"1"}',
                ],
                ['entity_id = ?' => 42]
            );
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturn('tbl_idem');

        (new IdempotencyStore($resource))->complete(42, 201, '{"a":1}', ['Retry-After' => '1']);
    }

    public function testCompleteStoresNoHeadersAsNull(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->expects($this->once())->method('update')->with(
            'tbl_idem',
            $this->callback(static fn (array $data): bool => $data['response_headers'] === null),
            ['entity_id = ?' => 5]
        );
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturn('tbl_idem');

        (new IdempotencyStore($resource))->complete(5, 200, '{}');
    }

    public function testReplayReturnsStoredHeaders(): void
    {
        $row = [
            'entity_id' => 3, 'fingerprint' => 'fp', 'state' => 'done', 'response_status' => 200,
            'response_body' => '{"a":1}', 'response_headers' => '{"Retry-After":"1"}',
            'created_at' => gmdate('Y-m-d H:i:s'), 'expires_at' => gmdate('Y-m-d H:i:s', time() + 3600),
        ];
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('insert')->willThrowException(new \Magento\Framework\DB\Adapter\DuplicateException());
        $select = $this->createMock(\Magento\Framework\DB\Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $connection->method('select')->willReturn($select);
        $connection->method('fetchRow')->willReturn($row);
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturn('tbl_idem');

        $begun = (new IdempotencyStore($resource))->begin(1, 'scope', 'fp');

        $this->assertSame(
            ['status' => 200, 'body' => '{"a":1}', 'headers' => ['Retry-After' => '1']],
            $begun['replay']
        );
    }

    public function testReleaseOnlyDeletesInFlightRows(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->expects($this->once())
            ->method('delete')
            ->with('tbl_idem', ['entity_id = ?' => 7, 'state = ?' => 'in_flight']);
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturn('tbl_idem');

        (new IdempotencyStore($resource))->release(7);
    }
}
