<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Session;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;

/**
 * Reads and writes the falconmedia_agentic_session table. Native quote and order rows are never touched here.
 */
class SessionRepository
{
    private const TABLE = 'falconmedia_agentic_session';
    private const LOOKUP_BATCH = 1000;

    /**
     * Initializes dependencies.
     *
     * @param ResourceConnection $resource
     */
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /**
     * Insert.
     *
     * @param array $data
     * @return int
     */
    public function insert(array $data): int
    {
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $connection->insert($table, $data);

        return (int)$connection->lastInsertId($table);
    }

    /**
     * Find by public id.
     *
     * @param string $publicId
     * @param int $clientId
     * @return array<string, mixed>|null
     */
    public function findByPublicId(string $publicId, int $clientId): ?array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName(self::TABLE))
            ->where('public_id = ?', $publicId)
            ->where('client_id = ?', $clientId);
        $row = $connection->fetchRow($select);

        return $row ?: null;
    }

    /**
     * Find by order id.
     *
     * @param int $orderId
     * @return array<string, mixed>|null
     */
    public function findByOrderId(int $orderId): ?array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName(self::TABLE))
            ->where('order_id = ?', $orderId);
        $row = $connection->fetchRow($select);

        return $row ?: null;
    }

    /**
     * Selects the ids of orders placed through a checkout session, for use as a subquery.
     *
     * @param int[]|null $clientIds null for every client
     * @return Select
     */
    public function selectOrderIds(?array $clientIds = null): Select
    {
        $select = $this->resource->getConnection()->select()
            ->from($this->resource->getTableName(self::TABLE), ['order_id'])
            ->where('order_id IS NOT NULL');
        if ($clientIds !== null) {
            $select->where('client_id IN (?)', $clientIds ?: [0]);
        }

        return $select;
    }

    /**
     * Returns the client id per order id; orders without a checkout session are left out.
     *
     * @param int[] $orderIds
     * @return array<int, string>
     */
    public function getClientIdsByOrderIds(array $orderIds): array
    {
        $connection = $this->resource->getConnection();
        $clientIds = [];
        foreach (array_chunk($orderIds, self::LOOKUP_BATCH) as $batch) {
            $select = $connection->select()
                ->from($this->resource->getTableName(self::TABLE), ['order_id', 'client_id'])
                ->where('order_id IN (?)', $batch);
            $clientIds += $connection->fetchPairs($select);
        }

        return $clientIds;
    }

    /**
     * Update.
     *
     * @param int $id
     * @param array $data
     */
    public function update(int $id, array $data): void
    {
        $this->resource->getConnection()->update(
            $this->resource->getTableName(self::TABLE),
            $data,
            ['entity_id = ?' => $id]
        );
    }

    /**
     * Moves a session between states in one conditional statement, so only one caller wins a race.
     *
     * @param int $id
     * @param string $from
     * @param string $to
     * @return bool
     */
    public function transition(int $id, string $from, string $to): bool
    {
        $affected = $this->resource->getConnection()->update(
            $this->resource->getTableName(self::TABLE),
            ['state' => $to],
            ['entity_id = ?' => $id, 'state = ?' => $from]
        );

        return $affected === 1;
    }

    /**
     * Lists unfinished sessions past their expiry, after the given id, with the quote they belong to.
     *
     * @param int $limit
     * @param int $afterId
     * @return array<int, array<string, mixed>>
     */
    public function findExpired(int $limit, int $afterId = 0): array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName(self::TABLE), ['entity_id', 'quote_id'])
            ->where('expires_at < ?', gmdate('Y-m-d H:i:s'))
            ->where('entity_id > ?', $afterId)
            ->where('state IN (?)', [
                StatusMapper::STATE_OPEN,
                StatusMapper::STATE_CANCELED,
                StatusMapper::STATE_UPDATING,
            ])
            ->order('entity_id ASC')
            ->limit($limit);

        return $connection->fetchAll($select);
    }

    /**
     * Counts the sessions a client still has open in a store view.
     *
     * @param int $clientId
     * @param int $storeId
     * @return int
     */
    public function countOpen(int $clientId, int $storeId): int
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName(self::TABLE), ['COUNT(*)'])
            ->where('client_id = ?', $clientId)
            ->where('store_id = ?', $storeId)
            ->where('state IN (?)', [StatusMapper::STATE_OPEN, StatusMapper::STATE_UPDATING])
            ->where('expires_at >= ?', gmdate('Y-m-d H:i:s'));

        return (int)$connection->fetchOne($select);
    }

    /**
     * Clears the stored buyer and fulfillment details of finished sessions after the retention period.
     *
     * @param int $retentionDays
     * @return int
     */
    public function scrubPersonalData(int $retentionDays): int
    {
        return (int)$this->resource->getConnection()->update(
            $this->resource->getTableName(self::TABLE),
            ['buyer' => null, 'fulfillment_details' => null],
            [
                'state IN (?)' => [StatusMapper::STATE_COMPLETED, StatusMapper::STATE_CANCELED],
                'updated_at < ?' => gmdate('Y-m-d H:i:s', time() - $retentionDays * 86400),
                '(buyer IS NOT NULL OR fulfillment_details IS NOT NULL)',
            ]
        );
    }

    /**
     * Deletes one session row.
     *
     * @param int $id
     */
    public function delete(int $id): void
    {
        $this->resource->getConnection()->delete(
            $this->resource->getTableName(self::TABLE),
            ['entity_id = ?' => $id]
        );
    }

    /**
     * Runs the callback in one database transaction.
     *
     * @param callable $callback
     * @return mixed
     * @throws \Throwable
     */
    public function transactional(callable $callback): mixed
    {
        $connection = $this->resource->getConnection();
        $connection->beginTransaction();
        try {
            $result = $callback();
            $connection->commit();
        } catch (\Throwable $throwable) {
            $connection->rollBack();
            throw $throwable;
        }

        return $result;
    }

    /**
     * Returns open, uninvoiced orders of checkout sessions, oldest session first.
     *
     * @param int $limit
     * @param int $afterId
     * @return array<int, array<string, string>>
     */
    public function findOpenOrders(int $limit, int $afterId): array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from(['s' => $this->resource->getTableName(self::TABLE)], ['entity_id', 'order_id'])
            ->join(['o' => $this->resource->getTableName('sales_order')], 'o.entity_id = s.order_id', [
                'store_id',
                'created_at',
            ])
            ->join(['p' => $this->resource->getTableName('sales_order_payment')], 'p.parent_id = o.entity_id', [
                'method',
            ])
            ->where('o.state IN (?)', ['new', 'pending_payment'])
            ->where('COALESCE(o.total_invoiced, 0) = 0')
            ->where('s.entity_id > ?', $afterId)
            ->order('s.entity_id ASC')
            ->limit($limit);

        return $connection->fetchAll($select);
    }
}
