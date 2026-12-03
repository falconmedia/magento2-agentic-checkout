<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Webhook;

use Magento\Framework\App\ResourceConnection;

/**
 * Persists outbound webhook events and their delivery state.
 */
class OutboxRepository
{
    public const MAX_ATTEMPTS = 8;
    private const REDACTED = '[redacted]';
    private const TABLE = 'falconmedia_agentic_webhook_outbox';
    private const MAX_BACKOFF_SECONDS = 21600;

    /**
     * Initializes dependencies.
     *
     * @param ResourceConnection $resource
     */
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /**
     * Enqueue.
     *
     * @param int $storeId
     * @param int|null $orderId
     * @param string $eventType
     * @param string $payload
     */
    public function enqueue(int $storeId, ?int $orderId, string $eventType, string $payload): void
    {
        $this->resource->getConnection()->insert($this->resource->getTableName(self::TABLE), [
            'store_id' => $storeId,
            'order_id' => $orderId,
            'event_type' => $eventType,
            'payload' => $payload,
            'status' => 'pending',
            'next_attempt_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Fetch due.
     *
     * @param int $limit
     * @return array<int, array<string, mixed>>
     */
    public function fetchDue(int $limit): array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName(self::TABLE))
            ->where('status = ?', 'pending')
            ->where('next_attempt_at <= ?', gmdate('Y-m-d H:i:s'))
            ->order('entity_id ASC')
            ->limit($limit);

        return $connection->fetchAll($select);
    }

    /**
     * Mark sent.
     *
     * @param int $id
     */
    public function markSent(int $id): void
    {
        $this->update($id, [
            'status' => 'sent',
            'sent_at' => gmdate('Y-m-d H:i:s'),
            'last_error' => null,
            'payload' => $this->redactedPayload($id),
        ]);
    }

    /**
     * Schedules the next attempt with exponential backoff, or gives up after the attempt limit.
     *
     * @param int $id
     * @param int $attemptsSoFar
     * @param string $error
     */
    public function markFailed(int $id, int $attemptsSoFar, string $error): void
    {
        $attempts = $attemptsSoFar + 1;
        $data = [
            'attempts' => $attempts,
            'status' => $attempts >= self::MAX_ATTEMPTS ? 'failed' : 'pending',
            'next_attempt_at' => gmdate('Y-m-d H:i:s', time() + $this->backoffSeconds($attempts)),
            'last_error' => mb_substr($error, 0, 255),
        ];
        if ($attempts >= self::MAX_ATTEMPTS) {
            $data['payload'] = $this->redactedPayload($id);
        }
        $this->update($id, $data);
    }

    /**
     * Backoff seconds.
     *
     * @param int $attempts
     * @return int
     */
    public function backoffSeconds(int $attempts): int
    {
        return min(self::MAX_BACKOFF_SECONDS, 60 * (2 ** max(0, $attempts - 1)));
    }

    /**
     * Delete finished older than.
     *
     * @param int $days
     * @return int
     */
    public function deleteFinishedOlderThan(int $days): int
    {
        return (int)$this->resource->getConnection()->delete(
            $this->resource->getTableName(self::TABLE),
            ['status IN (?)' => ['sent', 'failed'], 'created_at < ?' => gmdate('Y-m-d H:i:s', time() - $days * 86400)]
        );
    }

    /**
     * Replaces the pay URL, which can carry a payment token, so finished rows keep no usable link.
     *
     * @param string $payload
     * @return string
     */
    public function redact(string $payload): string
    {
        $decoded = json_decode($payload, true);
        if (!is_array($decoded) || !isset($decoded['data']['permalink_url'])) {
            return $payload;
        }
        $decoded['data']['permalink_url'] = self::REDACTED;

        return (string)json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Reads the stored payload of a row and returns it redacted.
     *
     * @param int $id
     * @return string
     */
    private function redactedPayload(int $id): string
    {
        $connection = $this->resource->getConnection();
        $payload = $connection->fetchOne(
            $connection->select()
                ->from($this->resource->getTableName(self::TABLE), ['payload'])
                ->where('entity_id = ?', $id)
        );

        return $this->redact((string)$payload);
    }

    /**
     * Update.
     *
     * @param int $id
     * @param array $data
     */
    private function update(int $id, array $data): void
    {
        $this->resource->getConnection()->update(
            $this->resource->getTableName(self::TABLE),
            $data,
            ['entity_id = ?' => $id]
        );
    }
}
