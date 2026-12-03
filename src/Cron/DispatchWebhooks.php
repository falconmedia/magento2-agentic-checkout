<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Cron;

use FalconMedia\AgenticCheckout\Model\Webhook\OutboxRepository;
use FalconMedia\AgenticCheckout\Model\Webhook\WebhookSender;

/**
 * Sends due outbox events and schedules retries with exponential backoff.
 */
class DispatchWebhooks
{
    private const BATCH = 50;

    /**
     * Initializes dependencies.
     *
     * @param OutboxRepository $outbox
     * @param WebhookSender $sender
     */
    public function __construct(
        private readonly OutboxRepository $outbox,
        private readonly WebhookSender $sender
    ) {
    }

    /**
     * Execute.
     */
    public function execute(): void
    {
        foreach ($this->outbox->fetchDue(self::BATCH) as $event) {
            $error = $this->sender->send((int)$event['store_id'], (string)$event['payload']);
            if ($error === null) {
                $this->outbox->markSent((int)$event['entity_id']);
                continue;
            }
            $this->outbox->markFailed((int)$event['entity_id'], (int)$event['attempts'], $error);
        }
    }
}
