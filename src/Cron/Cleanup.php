<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Cron;

use FalconMedia\AgenticCheckout\Model\Idempotency\IdempotencyStore;
use FalconMedia\AgenticCheckout\Model\Security\ThrottleStore;
use FalconMedia\AgenticCheckout\Model\Session\QuoteBuilder;
use FalconMedia\AgenticCheckout\Model\Session\SessionRepository;
use FalconMedia\AgenticCheckout\Model\Webhook\OutboxRepository;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\CartRepositoryInterface;
use Psr\Log\LoggerInterface;

/**
 * Removes expired idempotency keys, expired sessions with their quotes, and old delivered webhooks.
 */
class Cleanup
{
    private const BATCH = 200;
    private const MAX_BATCHES = 50;
    private const OUTBOX_RETENTION_DAYS = 30;
    private const PERSONAL_DATA_RETENTION_DAYS = 30;

    /**
     * Initializes dependencies.
     *
     * @param IdempotencyStore $idempotency
     * @param ThrottleStore $throttle
     * @param SessionRepository $sessions
     * @param QuoteBuilder $quoteBuilder
     * @param CartRepositoryInterface $cartRepository
     * @param OutboxRepository $outbox
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly IdempotencyStore $idempotency,
        private readonly ThrottleStore $throttle,
        private readonly SessionRepository $sessions,
        private readonly QuoteBuilder $quoteBuilder,
        private readonly CartRepositoryInterface $cartRepository,
        private readonly OutboxRepository $outbox,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Execute.
     */
    public function execute(): void
    {
        $this->idempotency->deleteExpired();
        $this->throttle->deleteExpired();
        $this->sessions->scrubPersonalData(self::PERSONAL_DATA_RETENTION_DAYS);
        $this->outbox->deleteFinishedOlderThan(self::OUTBOX_RETENTION_DAYS);
        $afterId = 0;
        for ($batch = 0; $batch < self::MAX_BATCHES; $batch++) {
            $rows = $this->sessions->findExpired(self::BATCH, $afterId);
            if ($rows === []) {
                break;
            }
            foreach ($rows as $row) {
                $afterId = max($afterId, (int)$row['entity_id']);
                $this->remove($row);
            }
        }
    }

    /**
     * Deletes the quote and the session row; a session whose quote is gone only loses its row.
     *
     * @param array $row
     */
    private function remove(array $row): void
    {
        try {
            if (!empty($row['quote_id'])) {
                try {
                    $this->cartRepository->delete($this->quoteBuilder->load((int)$row['quote_id']));
                } catch (NoSuchEntityException) {
                    // The quote was already removed.
                    $row['quote_id'] = null;
                }
            }
            $this->sessions->delete((int)$row['entity_id']);
        } catch (\Throwable $throwable) {
            $this->logger->warning('Agentic checkout cleanup skipped a session: ' . get_class($throwable));
        }
    }
}
