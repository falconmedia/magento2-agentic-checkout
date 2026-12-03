<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Session;

use FalconMedia\AgenticCheckout\Api\SessionServiceInterface;
use FalconMedia\AgenticCheckout\Model\Api\ApiException;
use FalconMedia\AgenticCheckout\Model\Api\ApiResponse;
use FalconMedia\AgenticCheckout\Model\Config;
use FalconMedia\AgenticCheckout\Model\Payment\HandlerPool;
use FalconMedia\AgenticCheckout\Model\Webhook\Events;
use FalconMedia\AgenticCheckout\Model\Webhook\WebhookEnqueuer;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Model\Quote;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;

/**
 * Runs the checkout session lifecycle on top of a real quote and normal order placement.
 */
class SessionService implements SessionServiceInterface
{
    /**
     * Initializes dependencies.
     *
     * @param Config $config
     * @param SessionRepository $sessions
     * @param QuoteBuilder $quoteBuilder
     * @param SessionPresenter $presenter
     * @param HandlerPool $handlerPool
     * @param WebhookEnqueuer $webhookEnqueuer
     * @param OrderRepositoryInterface $orderRepository
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly Config $config,
        private readonly SessionRepository $sessions,
        private readonly QuoteBuilder $quoteBuilder,
        private readonly SessionPresenter $presenter,
        private readonly HandlerPool $handlerPool,
        private readonly WebhookEnqueuer $webhookEnqueuer,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritdoc
     */
    public function create(array $data, int $clientId, int $storeId): ApiResponse
    {
        $maxOpen = $this->config->getMaxOpenSessions($storeId);
        if ($maxOpen > 0 && $this->sessions->countOpen($clientId, $storeId) >= $maxOpen) {
            throw new ApiException(
                429,
                ApiException::TYPE_INVALID_REQUEST,
                'too_many_sessions',
                __('Too many open checkout sessions.')->render(),
                null,
                ['Retry-After' => '60']
            );
        }
        $quote = $this->quoteBuilder->createQuote();
        $problems = $this->quoteBuilder->replaceItems($quote, $data['items'], $storeId);
        $row = [
            'public_id' => 'cs_' . bin2hex(random_bytes(16)),
            'client_id' => $clientId,
            'store_id' => $storeId,
            'quote_id' => (int)$quote->getId(),
            'state' => StatusMapper::STATE_OPEN,
            'buyer' => null,
            'fulfillment_details' => null,
            'expires_at' => $this->expiry($storeId),
        ];
        $this->applyData($quote, $row, $data);
        $this->quoteBuilder->collect($quote, $storeId, null);
        $this->quoteBuilder->save($quote);
        $row['entity_id'] = $this->sessions->insert($row);

        return new ApiResponse(201, $this->presenter->present($row, $quote, null, $problems));
    }

    /**
     * @inheritdoc
     */
    public function retrieve(string $sessionId, int $clientId): ApiResponse
    {
        $row = $this->requireRow($sessionId, $clientId);

        return new ApiResponse(200, $this->presentRow($row));
    }

    /**
     * @inheritdoc
     */
    public function update(string $sessionId, array $data, int $clientId): ApiResponse
    {
        $row = $this->requireRow($sessionId, $clientId);
        $this->requireOpen($row);
        $this->lock($row, StatusMapper::STATE_UPDATING);
        try {
            $storeId = (int)$row['store_id'];
            $quote = $this->requireQuote($row);
            $problems = [];
            if (isset($data['items'])) {
                $problems = $this->quoteBuilder->replaceItems($quote, $data['items'], $storeId);
            }
            $this->applyData($quote, $row, $data);
            $this->quoteBuilder->collect($quote, $storeId, $data['selected_fulfillment_options'] ?? null);
            $this->quoteBuilder->save($quote);
            $this->persist($row, ['buyer' => $row['buyer'], 'fulfillment_details' => $row['fulfillment_details']]);
            $session = $this->presenter->present($row, $quote, null, $problems);
        } finally {
            $this->sessions->transition(
                (int)$row['entity_id'],
                StatusMapper::STATE_UPDATING,
                StatusMapper::STATE_OPEN
            );
        }

        return new ApiResponse(200, $session);
    }

    /**
     * @inheritdoc
     */
    public function complete(string $sessionId, array $data, int $clientId): ApiResponse
    {
        $row = $this->requireRow($sessionId, $clientId);
        $this->requireOpen($row);
        $storeId = (int)$row['store_id'];
        $paymentData = $data['payment_data'];
        $handler = $this->handlerPool->resolve($paymentData['handler_id'] ?? null, $storeId);
        if ($handler === null) {
            throw $this->handlerError($storeId, isset($paymentData['handler_id']));
        }
        $this->lock($row, StatusMapper::STATE_IN_PROGRESS);
        try {
            $quote = $this->requireQuote($row);
            $this->applyBuyer($quote, $row, $data);
            $email = $this->contactEmail($row, $quote);
            if ($email === '') {
                throw new ApiException(
                    400,
                    ApiException::TYPE_INVALID_REQUEST,
                    'missing',
                    __('The buyer email is required.')->render(),
                    '$.buyer'
                );
            }
            $quote->setCustomerEmail($email);
            $this->quoteBuilder->applyBilling($quote, $paymentData['billing_address'] ?? null);
            $this->quoteBuilder->collect($quote, $storeId, null);
            $this->quoteBuilder->save($quote);
            if ($this->presenter->present($row, $quote)['status'] !== StatusMapper::STATUS_READY) {
                throw new ApiException(
                    400,
                    ApiException::TYPE_INVALID_REQUEST,
                    'session_not_ready',
                    __('The checkout session is not ready for payment.')->render()
                );
            }
            $orderId = $handler->placeOrder($quote, $paymentData, $data['authentication_result'] ?? null, $storeId);
        } catch (\Throwable $exception) {
            $this->sessions->transition(
                (int)$row['entity_id'],
                StatusMapper::STATE_IN_PROGRESS,
                StatusMapper::STATE_OPEN
            );
            throw $exception;
        }

        return new ApiResponse(200, $this->finish($row, $quote, $orderId));
    }

    /**
     * @inheritdoc
     */
    public function cancel(string $sessionId, int $clientId): ApiResponse
    {
        $row = $this->requireRow($sessionId, $clientId);
        if (!$this->sessions->transition(
            (int)$row['entity_id'],
            StatusMapper::STATE_OPEN,
            StatusMapper::STATE_CANCELED
        )) {
            throw new ApiException(
                405,
                ApiException::TYPE_INVALID_REQUEST,
                'session_not_cancelable',
                __('The checkout session can no longer be canceled.')->render(),
                null,
                ['Allow' => 'GET']
            );
        }
        $row['state'] = StatusMapper::STATE_CANCELED;
        $quote = $this->findQuote($row);
        if ($quote === null) {
            return new ApiResponse(200, $this->presenter->presentCanceled($row));
        }
        $quote->setIsActive(false);
        $this->quoteBuilder->save($quote);

        return new ApiResponse(200, $this->presenter->present($row, $quote));
    }

    /**
     * Records the placed order and queues the webhook; a storage failure is logged, not rethrown.
     *
     * @param array $row
     * @param Quote $quote
     * @param int $orderId
     * @return array<string, mixed>
     */
    private function finish(array $row, Quote $quote, int $orderId): array
    {
        $row['state'] = StatusMapper::STATE_COMPLETED;
        $row['order_id'] = $orderId;
        $changes = ['state' => $row['state'], 'order_id' => $orderId, 'buyer' => $row['buyer']];
        $order = $this->findOrder($orderId);
        try {
            $this->sessions->transactional(function () use ($row, $changes, $order): void {
                $this->persist($row, $changes);
                if ($order !== null) {
                    $this->webhookEnqueuer->enqueue(Events::ORDER_CREATE, $row, $order);
                }
            });
        } catch (\Throwable $throwable) {
            $this->logger->error(
                'Agentic checkout could not store the completed session',
                ['class' => get_class($throwable), 'order_id' => $orderId]
            );
            try {
                $this->persist($row, $changes);
            } catch (\Throwable $retry) {
                $this->logger->critical(
                    'Agentic checkout could not mark the session completed',
                    ['class' => get_class($retry), 'order_id' => $orderId]
                );
            }
        }

        return $this->presenter->present($row, $quote, $order);
    }

    /**
     * Present row.
     *
     * @param array $row
     * @return array<string, mixed>
     */
    private function presentRow(array $row): array
    {
        $quote = $this->findQuote($row);
        $order = !empty($row['order_id']) ? $this->findOrder((int)$row['order_id']) : null;
        if ($quote !== null) {
            return $this->presenter->present($row, $quote, $order);
        }
        if ($order !== null) {
            return $this->presenter->presentFromOrder($row, $order);
        }
        if ($row['state'] === StatusMapper::STATE_CANCELED) {
            return $this->presenter->presentCanceled($row);
        }

        throw $this->notFound();
    }

    /**
     * Moves an open session into a working state so a second request cannot run at the same time.
     *
     * @param array $row
     * @param string $state
     */
    private function lock(array $row, string $state): void
    {
        if (!$this->sessions->transition((int)$row['entity_id'], StatusMapper::STATE_OPEN, $state)) {
            throw $this->busy();
        }
    }

    /**
     * Loads the quote of a session, or null when it no longer exists.
     *
     * @param array $row
     * @return Quote|null
     */
    private function findQuote(array $row): ?Quote
    {
        if (empty($row['quote_id'])) {
            return null;
        }
        try {
            return $this->quoteBuilder->load((int)$row['quote_id']);
        } catch (NoSuchEntityException) {
            return null;
        }
    }

    /**
     * Loads the quote of a session that still has to be worked on.
     *
     * @param array $row
     * @return Quote
     */
    private function requireQuote(array $row): Quote
    {
        $quote = $this->findQuote($row);
        if ($quote === null) {
            throw $this->notFound();
        }

        return $quote;
    }

    /**
     * Loads the order of a session, or null when it cannot be read.
     *
     * @param int $orderId
     * @return Order|null
     */
    private function findOrder(int $orderId): ?Order
    {
        try {
            /** @var Order $order */
            $order = $this->orderRepository->get($orderId);

            return $order;
        } catch (NoSuchEntityException) {
            return null;
        }
    }

    /**
     * Not found.
     *
     * @return ApiException
     */
    private function notFound(): ApiException
    {
        return new ApiException(
            404,
            ApiException::TYPE_INVALID_REQUEST,
            'not_found',
            __('Checkout session not found.')->render()
        );
    }

    /**
     * Busy.
     *
     * @return ApiException
     */
    private function busy(): ApiException
    {
        return new ApiException(
            409,
            ApiException::TYPE_INVALID_REQUEST,
            'session_busy',
            __('The checkout session is being processed.')->render()
        );
    }

    /**
     * Require row.
     *
     * @param string $sessionId
     * @param int $clientId
     * @return array<string, mixed>
     */
    private function requireRow(string $sessionId, int $clientId): array
    {
        $row = $this->sessions->findByPublicId($sessionId, $clientId);
        $expired = $row !== null && $row['state'] === StatusMapper::STATE_OPEN
            && strtotime((string)$row['expires_at'] . ' UTC') < time();
        if ($row === null || $expired) {
            throw $this->notFound();
        }

        return $row;
    }

    /**
     * Require open.
     *
     * @param array $row
     */
    private function requireOpen(array $row): void
    {
        if (in_array($row['state'], [StatusMapper::STATE_UPDATING, StatusMapper::STATE_IN_PROGRESS], true)) {
            throw $this->busy();
        }
        if ($row['state'] !== StatusMapper::STATE_OPEN) {
            throw new ApiException(
                405,
                ApiException::TYPE_INVALID_REQUEST,
                'session_not_open',
                __('The checkout session can no longer be changed.')->render(),
                null,
                ['Allow' => 'GET']
            );
        }
    }

    /**
     * Applies buyer, fulfillment details and the new expiry to the quote and the row, without saving.
     *
     * @param Quote $quote
     * @param array $row
     * @param array $data
     */
    private function applyData(Quote $quote, array &$row, array $data): void
    {
        $this->applyBuyer($quote, $row, $data);
        if (array_key_exists('fulfillment_details', $data)) {
            if ($data['fulfillment_details'] === null) {
                $this->quoteBuilder->clearFulfillmentDetails($quote);
                $row['fulfillment_details'] = null;
            } else {
                $this->quoteBuilder->applyFulfillmentDetails($quote, $data['fulfillment_details']);
                $row['fulfillment_details'] = $this->encode($data['fulfillment_details']);
                if (!empty($data['fulfillment_details']['email']) && !$quote->getCustomerEmail()) {
                    $quote->setCustomerEmail($data['fulfillment_details']['email']);
                }
            }
        }
        $row['expires_at'] = $this->expiry((int)$row['store_id']);
    }

    /**
     * Sets or clears the buyer: an absent key keeps it, null removes it.
     *
     * @param Quote $quote
     * @param array $row
     * @param array $data
     */
    private function applyBuyer(Quote $quote, array &$row, array $data): void
    {
        if (!array_key_exists('buyer', $data)) {
            return;
        }
        if ($data['buyer'] === null) {
            $this->quoteBuilder->clearBuyer($quote);
            $row['buyer'] = null;

            return;
        }
        $this->quoteBuilder->applyBuyer($quote, $data['buyer']);
        $row['buyer'] = $this->encode($data['buyer']);
    }

    /**
     * Persist.
     *
     * @param array $row
     * @param array $changes
     */
    private function persist(array $row, array $changes): void
    {
        $changes['expires_at'] = $row['expires_at'];
        $this->sessions->update((int)$row['entity_id'], $changes);
    }

    /**
     * Contact email.
     *
     * @param array $row
     * @param Quote $quote
     * @return string
     */
    private function contactEmail(array $row, Quote $quote): string
    {
        if ((string)$quote->getCustomerEmail() !== '') {
            return (string)$quote->getCustomerEmail();
        }
        $details = $row['fulfillment_details'] ? json_decode((string)$row['fulfillment_details'], true) : [];

        return (string)($details['email'] ?? '');
    }

    /**
     * Handler error.
     *
     * @param int $storeId
     * @param bool $handlerRequested
     * @return ApiException
     */
    private function handlerError(int $storeId, bool $handlerRequested): ApiException
    {
        if ($this->handlerPool->getAvailable($storeId) === []) {
            return new ApiException(
                503,
                ApiException::TYPE_SERVICE_UNAVAILABLE,
                'checkout_completion_disabled',
                __(
                    'Completing checkout sessions is not available. A payment method with a pay URL provider is needed.'
                )->render()
            );
        }

        return new ApiException(
            400,
            ApiException::TYPE_INVALID_REQUEST,
            $handlerRequested ? 'invalid' : 'missing',
            __('The payment handler is not supported.')->render(),
            '$.payment_data.handler_id'
        );
    }

    /**
     * Expiry.
     *
     * @param int $storeId
     * @return string
     */
    private function expiry(int $storeId): string
    {
        return gmdate('Y-m-d H:i:s', time() + $this->config->getSessionTtlMinutes($storeId) * 60);
    }

    /**
     * Encode.
     *
     * @param array $data
     * @return string
     */
    private function encode(array $data): string
    {
        return (string)json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
