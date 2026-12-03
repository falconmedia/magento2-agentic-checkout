<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Payment;

use FalconMedia\AgenticCheckout\Api\PaymentHandlerInterface;
use FalconMedia\AgenticCheckout\Model\Api\ApiException;
use FalconMedia\AgenticCheckout\Model\Config;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\CartManagementInterface;
use Magento\Quote\Api\Data\CartInterface;
use Magento\Quote\Api\Data\PaymentInterfaceFactory;
use Magento\Quote\Api\PaymentMethodManagementInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;

/**
 * Places the order with the configured payment method and leaves it pending payment, so the buyer pays on the store.
 */
class HostedPaymentHandler implements PaymentHandlerInterface
{
    public const ID = 'hosted_payment';

    /**
     * Initializes dependencies.
     *
     * @param Config $config
     * @param CartManagementInterface $cartManagement
     * @param PaymentMethodManagementInterface $paymentMethodManagement
     * @param PaymentInterfaceFactory $paymentFactory
     * @param OrderRepositoryInterface $orderRepository
     * @param PayUrlProviderPool $payUrlProviders
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly Config $config,
        private readonly CartManagementInterface $cartManagement,
        private readonly PaymentMethodManagementInterface $paymentMethodManagement,
        private readonly PaymentInterfaceFactory $paymentFactory,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly PayUrlProviderPool $payUrlProviders,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getId(): string
    {
        return self::ID;
    }

    /**
     * @inheritdoc
     */
    public function isAvailable(int $storeId): bool
    {
        $code = $this->config->getPaymentMethodCode($storeId);

        return $this->payUrlProviders->has($code) && $this->config->isPaymentMethodActive($code, $storeId);
    }

    /**
     * @inheritdoc
     */
    public function describe(int $storeId): array
    {
        return [
            'id' => self::ID,
            'name' => 'com.falconmedia.hosted_payment',
            'version' => '2026-01-16',
            'spec' => 'https://github.com/falconmedia/magento2-agentic-checkout',
            'requires_delegate_payment' => false,
            'requires_pci_compliance' => false,
            'psp' => '',
            'config_schema' => '',
            'instrument_schemas' => [],
            'config' => new \stdClass(),
        ];
    }

    /**
     * @inheritdoc
     */
    public function placeOrder(
        CartInterface $quote,
        array $paymentData,
        ?array $authenticationResult,
        int $storeId
    ): int {
        $payment = $this->paymentFactory->create();
        $payment->setMethod($this->config->getPaymentMethodCode($storeId));
        try {
            $this->paymentMethodManagement->set((int)$quote->getId(), $payment);
            $orderId = (int)$this->cartManagement->placeOrder((int)$quote->getId());
        } catch (LocalizedException $exception) {
            $this->logger->warning(
                'Agentic checkout order placement failed',
                [
                    'class' => get_class($exception),
                    'message' => $exception->getMessage(),
                    'quote_id' => (int)$quote->getId(),
                ]
            );
            throw new ApiException(
                422,
                ApiException::TYPE_PROCESSING_ERROR,
                'order_placement_failed',
                __('The order could not be placed: %1', $exception->getMessage())->render(),
                '$.payment_data.handler_id'
            );
        }
        $this->markPendingPayment($orderId, $storeId);

        return $orderId;
    }

    /**
     * Mark pending payment.
     *
     * @param int $orderId
     * @param int $storeId
     */
    private function markPendingPayment(int $orderId, int $storeId): void
    {
        $status = $this->config->getOrderStatus($storeId);
        if ($status === '') {
            return;
        }
        try {
            $order = $this->orderRepository->get($orderId);
            $order->setState(Order::STATE_PENDING_PAYMENT)->setStatus($status);
            $this->orderRepository->save($order);
        } catch (\Throwable $throwable) {
            $this->logger->error(
                'Agentic checkout could not set the order status',
                ['class' => get_class($throwable), 'order_id' => $orderId]
            );
        }
    }
}
