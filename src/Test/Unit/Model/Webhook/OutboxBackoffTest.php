<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Test\Unit\Model\Webhook;

use FalconMedia\AgenticCheckout\Model\Webhook\OutboxRepository;
use Magento\Framework\App\ResourceConnection;
use PHPUnit\Framework\TestCase;

class OutboxBackoffTest extends TestCase
{
    public function testBackoffDoublesAndIsCapped(): void
    {
        $outbox = new OutboxRepository($this->createMock(ResourceConnection::class));

        $this->assertSame(60, $outbox->backoffSeconds(1));
        $this->assertSame(120, $outbox->backoffSeconds(2));
        $this->assertSame(240, $outbox->backoffSeconds(3));
        $this->assertSame(21600, $outbox->backoffSeconds(20));
        $this->assertSame(60, $outbox->backoffSeconds(0));
    }

    public function testRedactReplacesThePermalinkOnly(): void
    {
        $outbox = new OutboxRepository($this->createMock(ResourceConnection::class));
        $payload = (string)json_encode(
            ['type' => 'order_update', 'data' => ['permalink_url' => 'https://x/t/secret', 'status' => 'confirmed']]
        );

        $redacted = json_decode($outbox->redact($payload), true);

        $this->assertSame('[redacted]', $redacted['data']['permalink_url']);
        $this->assertSame('confirmed', $redacted['data']['status']);
    }

    public function testRedactLeavesPayloadsWithoutPermalinkUntouched(): void
    {
        $outbox = new OutboxRepository($this->createMock(ResourceConnection::class));

        $this->assertSame('{"data":{"a":1}}', $outbox->redact('{"data":{"a":1}}'));
        $this->assertSame('not json', $outbox->redact('not json'));
    }

    public function testMarkSentRedactsTheStoredPayload(): void
    {
        $stored = (string)json_encode(['data' => ['permalink_url' => 'https://x/t/secret']]);
        $connection = $this->createMock(\Magento\Framework\DB\Adapter\AdapterInterface::class);
        $select = $this->createMock(\Magento\Framework\DB\Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $connection->method('select')->willReturn($select);
        $connection->method('fetchOne')->willReturn($stored);
        $connection->expects($this->once())->method('update')->with(
            $this->anything(),
            $this->callback(static fn (array $d): bool => str_contains($d['payload'], '[redacted]')
                && !str_contains($d['payload'], 'secret')),
            $this->anything()
        );
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        (new OutboxRepository($resource))->markSent(7);
    }
}
