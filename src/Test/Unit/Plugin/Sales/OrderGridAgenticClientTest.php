<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Test\Unit\Plugin\Sales;

use FalconMedia\AgenticCheckout\Model\Session\SessionRepository;
use FalconMedia\AgenticCheckout\Plugin\Sales\OrderGridAgenticClient;
use Magento\Framework\DataObject;
use Magento\Framework\DB\Select;
use Magento\Sales\Model\ResourceModel\Order\Grid\Collection;
use PHPUnit\Framework\TestCase;

class OrderGridAgenticClientTest extends TestCase
{
    public function testOtherFieldsAreLeftToTheCollection(): void
    {
        $sessions = $this->createMock(SessionRepository::class);
        $sessions->expects($this->never())->method('selectOrderIds');
        $collection = $this->createMock(Collection::class);
        $collection->expects($this->never())->method('getSelect');
        $passed = [];
        $proceed = function (mixed $field, mixed $condition) use (&$passed): string {
            $passed = [$field, $condition];

            return 'proceeded';
        };

        $result = (new OrderGridAgenticClient($sessions))
            ->aroundAddFieldToFilter($collection, $proceed, 'status', ['eq' => 'pending']);

        $this->assertSame('proceeded', $result);
        $this->assertSame(['status', ['eq' => 'pending']], $passed);
    }

    /**
     * @dataProvider conditions
     */
    public function testClientFilterBecomesAnOrderIdSubquery(mixed $condition, ?array $clientIds): void
    {
        $subquery = $this->createMock(Select::class);
        $sessions = $this->createMock(SessionRepository::class);
        $sessions->expects($this->once())->method('selectOrderIds')->with($clientIds)->willReturn($subquery);
        $select = $this->createMock(Select::class);
        $select->expects($this->once())->method('where')->with('main_table.entity_id IN (?)', $subquery);
        $collection = $this->createMock(Collection::class);
        $collection->method('getSelect')->willReturn($select);

        $result = (new OrderGridAgenticClient($sessions))->aroundAddFieldToFilter(
            $collection,
            fn () => $this->fail('The virtual column must not reach the collection.'),
            OrderGridAgenticClient::FIELD,
            $condition
        );

        $this->assertSame($collection, $result);
    }

    /**
     * @return array<string, array{mixed, int[]|null}>
     */
    public static function conditions(): array
    {
        return [
            'every client' => [['eq' => 'any'], null],
            'one client' => [['eq' => '3'], [3]],
            'several clients' => [['in' => ['3', '4']], [3, 4]],
            'scalar' => ['3', [3]],
            'unsupported condition matches nothing' => [['like' => '%x%'], []],
        ];
    }

    public function testRowsGetTheClientIdWithOneQuery(): void
    {
        $agentic = new DataObject(['entity_id' => '10']);
        $regular = new DataObject(['entity_id' => '11']);
        $sessions = $this->createMock(SessionRepository::class);
        $sessions->expects($this->once())->method('getClientIdsByOrderIds')->with([10, 11])->willReturn([10 => '3']);
        $plugin = new OrderGridAgenticClient($sessions);
        $collection = $this->createMock(Collection::class);

        $plugin->afterGetItems($collection, [$agentic, $regular]);
        $result = $plugin->afterGetItems($collection, [$agentic, $regular]);

        $this->assertSame([$agentic, $regular], $result);
        $this->assertSame('3', $agentic->getData(OrderGridAgenticClient::FIELD));
        $this->assertNull($regular->getData(OrderGridAgenticClient::FIELD));
    }

    public function testAnEmptyGridRunsNoQuery(): void
    {
        $sessions = $this->createMock(SessionRepository::class);
        $sessions->expects($this->never())->method('getClientIdsByOrderIds');

        $this->assertSame(
            [],
            (new OrderGridAgenticClient($sessions))->afterGetItems($this->createMock(Collection::class), [])
        );
    }
}
