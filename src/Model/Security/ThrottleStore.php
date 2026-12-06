<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Security;

use Magento\Framework\App\ResourceConnection;

/**
 * Atomic counters with an expiry, shared by all nodes. Backs the rate limiter and the replay guard.
 */
class ThrottleStore
{
    private const TABLE = 'falconmedia_agentic_throttle';

    /**
     * Initializes dependencies.
     *
     * @param ResourceConnection $resource
     */
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /**
     * Counts one hit. The counter restarts when its window has passed.
     *
     * @param string $key
     * @param int $windowSeconds
     * @param int|null $now
     * @return array{hits: int, expires_at: int}
     */
    public function hit(string $key, int $windowSeconds, ?int $now = null): array
    {
        $now ??= time();
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $now = (int)$now;
        $connection->insertOnDuplicate(
            $table,
            [
                'throttle_key' => $key,
                'hits' => new \Zend_Db_Expr('LAST_INSERT_ID(1)'),
                'expires_at' => $now + $windowSeconds,
            ],
            [
                'hits' => new \Zend_Db_Expr('LAST_INSERT_ID(IF(expires_at <= ' . $now . ', 1, hits + 1))'),
                'expires_at' => new \Zend_Db_Expr(
                    'IF(expires_at <= ' . $now . ', ' . ($now + $windowSeconds) . ', expires_at)'
                ),
            ]
        );
        // LAST_INSERT_ID holds the hit count of this very statement, so concurrent requests cannot read each other's.
        $hits = (int)$connection->fetchOne('SELECT LAST_INSERT_ID()');
        $expiresAt = $connection->fetchOne(
            $connection->select()->from($table, ['expires_at'])->where('throttle_key = ?', $key)
        );

        return ['hits' => max(1, $hits), 'expires_at' => (int)($expiresAt ?: $now + $windowSeconds)];
    }

    /**
     * Deletes counters whose window has passed.
     *
     * @return int
     */
    public function deleteExpired(): int
    {
        return (int)$this->resource->getConnection()->delete(
            $this->resource->getTableName(self::TABLE),
            ['expires_at <= ?' => time()]
        );
    }
}
