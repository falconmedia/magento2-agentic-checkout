<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Client;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Encryption\EncryptorInterface;

/**
 * Stores API clients. The bearer key is kept as a SHA-256 hash, the signing secret encrypted because HMAC needs it.
 */
class ClientRepository
{
    private const TABLE = 'falconmedia_agentic_client';
    private const KEY_PREFIX = 'fmacp_';

    /**
     * Initializes dependencies.
     *
     * @param ResourceConnection $resource
     * @param EncryptorInterface $encryptor
     */
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly EncryptorInterface $encryptor
    ) {
    }

    /**
     * Creates a client and returns its plain credentials, which exist nowhere else afterwards.
     *
     * @param string $name
     * @return array{id: int, name: string, api_key: string, signing_secret: string}
     */
    public function create(string $name): array
    {
        $apiKey = self::KEY_PREFIX . bin2hex(random_bytes(24));
        $secret = bin2hex(random_bytes(32));
        $connection = $this->resource->getConnection();
        $connection->insert($this->resource->getTableName(self::TABLE), [
            'name' => mb_substr($name, 0, 128),
            'key_prefix' => substr($apiKey, 0, 12),
            'key_hash' => hash('sha256', $apiKey),
            'signing_secret' => $this->encryptor->encrypt($secret),
            'is_active' => 1,
        ]);

        return [
            'id' => (int)$connection->lastInsertId($this->resource->getTableName(self::TABLE)),
            'name' => $name,
            'api_key' => $apiKey,
            'signing_secret' => $secret,
        ];
    }

    /**
     * List all.
     *
     * @return array<int, array<string, mixed>> clients without any secret material
     */
    public function listAll(): array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from(
                $this->resource->getTableName(self::TABLE),
                ['entity_id', 'name', 'key_prefix', 'is_active', 'created_at', 'revoked_at']
            )
            ->order('entity_id ASC');

        return $connection->fetchAll($select);
    }

    /**
     * Find by id.
     *
     * @param int $id
     * @return array<string, mixed>|null client without any secret material
     */
    public function findById(int $id): ?array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from(
                $this->resource->getTableName(self::TABLE),
                ['entity_id', 'name', 'key_prefix', 'is_active', 'created_at', 'revoked_at']
            )
            ->where('entity_id = ?', $id);
        $row = $connection->fetchRow($select);

        return $row ?: null;
    }

    /**
     * Revoke.
     *
     * @param int $id
     * @return bool
     */
    public function revoke(int $id): bool
    {
        $connection = $this->resource->getConnection();
        $affected = $connection->update(
            $this->resource->getTableName(self::TABLE),
            ['is_active' => 0, 'revoked_at' => gmdate('Y-m-d H:i:s')],
            ['entity_id = ?' => $id, 'is_active = ?' => 1]
        );

        return $affected > 0;
    }

    /**
     * Authenticate.
     *
     * @param string $apiKey
     * @return array{id: int, name: string, signing_secret: string}|null
     */
    public function authenticate(string $apiKey): ?array
    {
        if (!str_starts_with($apiKey, self::KEY_PREFIX) || strlen($apiKey) > 128) {
            return null;
        }
        $hash = hash('sha256', $apiKey);
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName(self::TABLE))
            ->where('key_hash = ?', $hash)
            ->where('is_active = ?', 1);
        $row = $connection->fetchRow($select);
        if (!$row || !hash_equals((string)$row['key_hash'], $hash)) {
            return null;
        }

        return [
            'id' => (int)$row['entity_id'],
            'name' => (string)$row['name'],
            'signing_secret' => $this->encryptor->decrypt((string)$row['signing_secret']),
        ];
    }
}
