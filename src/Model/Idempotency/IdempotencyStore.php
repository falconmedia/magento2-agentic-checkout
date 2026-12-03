<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Idempotency;

use FalconMedia\AgenticCheckout\Model\Api\ApiException;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\DuplicateException;

/**
 * Idempotency-Key bookkeeping: replay, conflict, in-flight detection and 24 hour retention.
 */
class IdempotencyStore
{
    public const RETENTION_SECONDS = 86400;
    private const TABLE = 'falconmedia_agentic_idempotency';
    private const STALE_IN_FLIGHT_SECONDS = 600;

    /**
     * Initializes dependencies.
     *
     * @param ResourceConnection $resource
     */
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /**
     * Reserves the key. Returns the stored answer to replay, or null when the request should be processed.
     *
     * @param int $clientId
     * @param string $scopeHash
     * @param string $fingerprint
     * @param int|null $now
     * @return array{id: int, replay: array{status: int, body: string, headers: array<string, string>}|null}
     */
    public function begin(int $clientId, string $scopeHash, string $fingerprint, ?int $now = null): array
    {
        $now ??= time();
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        for ($attempt = 0; $attempt < 2; $attempt++) {
            try {
                $connection->insert($table, [
                    'client_id' => $clientId,
                    'scope_hash' => $scopeHash,
                    'fingerprint' => $fingerprint,
                    'state' => 'in_flight',
                    'created_at' => gmdate('Y-m-d H:i:s', $now),
                    'expires_at' => gmdate('Y-m-d H:i:s', $now + self::RETENTION_SECONDS),
                ]);

                return ['id' => (int)$connection->lastInsertId($table), 'replay' => null];
            } catch (DuplicateException) {
                $row = $connection->fetchRow($connection->select()->from($table)->where('scope_hash = ?', $scopeHash));
                if (!$row) {
                    continue;
                }
                if ($this->isDiscardable($row, $now)) {
                    $connection->delete($table, ['entity_id = ?' => (int)$row['entity_id']]);
                    continue;
                }

                return ['id' => 0, 'replay' => $this->resolveExisting($row, $fingerprint)];
            }
        }

        throw $this->inFlight();
    }

    /**
     * Complete.
     *
     * @param int $id
     * @param int $status
     * @param string $body
     * @param array $headers
     */
    public function complete(int $id, int $status, string $body, array $headers = []): void
    {
        $this->resource->getConnection()->update(
            $this->resource->getTableName(self::TABLE),
            [
                'state' => 'done',
                'response_status' => $status,
                'response_body' => $body,
                'response_headers' => $headers === [] ? null : (string)json_encode($headers),
            ],
            ['entity_id = ?' => $id]
        );
    }

    /**
     * Drops the reservation so a retry after a server error is processed as a fresh request.
     *
     * @param int $id
     */
    public function release(int $id): void
    {
        $this->resource->getConnection()->delete(
            $this->resource->getTableName(self::TABLE),
            ['entity_id = ?' => $id, 'state = ?' => 'in_flight']
        );
    }

    /**
     * Delete expired.
     *
     * @return int
     */
    public function deleteExpired(): int
    {
        return (int)$this->resource->getConnection()->delete(
            $this->resource->getTableName(self::TABLE),
            ['expires_at < ?' => gmdate('Y-m-d H:i:s')]
        );
    }

    /**
     * Is discardable.
     *
     * @param array $row
     * @param int $now
     * @return bool
     */
    private function isDiscardable(array $row, int $now): bool
    {
        if (strtotime((string)$row['expires_at'] . ' UTC') < $now) {
            return true;
        }

        return $row['state'] === 'in_flight'
            && strtotime((string)$row['created_at'] . ' UTC') < $now - self::STALE_IN_FLIGHT_SECONDS;
    }

    /**
     * Resolve existing.
     *
     * @param array $row
     * @param string $fingerprint
     * @return array{status: int, body: string, headers: array<string, string>}
     */
    private function resolveExisting(array $row, string $fingerprint): array
    {
        if (!hash_equals((string)$row['fingerprint'], $fingerprint)) {
            throw new ApiException(
                422,
                ApiException::TYPE_INVALID_REQUEST,
                'idempotency_conflict',
                __('Idempotency-Key has already been used with a different request body')->render()
            );
        }
        if ($row['state'] !== 'done') {
            throw $this->inFlight();
        }

        $headers = json_decode((string)($row['response_headers'] ?? ''), true);

        return [
            'status' => (int)$row['response_status'],
            'body' => (string)$row['response_body'],
            'headers' => is_array($headers) ? array_map('strval', $headers) : [],
        ];
    }

    /**
     * In flight.
     *
     * @return ApiException
     */
    private function inFlight(): ApiException
    {
        return new ApiException(
            409,
            ApiException::TYPE_INVALID_REQUEST,
            'idempotency_in_flight',
            __('A request with this Idempotency-Key is currently being processed')->render(),
            null,
            ['Retry-After' => '1']
        );
    }
}
