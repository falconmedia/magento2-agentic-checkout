<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\ViewModel\Adminhtml;

use FalconMedia\AgenticCheckout\Model\Client\ClientRepository;
use FalconMedia\AgenticCheckout\Model\Session\SessionRepository;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Agentic checkout details of the order shown on the admin order page.
 */
class OrderAgenticCheckout implements ArgumentInterface
{
    /**
     * Initializes dependencies.
     *
     * @param RequestInterface $request
     * @param SessionRepository $sessions
     * @param ClientRepository $clients
     */
    public function __construct(
        private readonly RequestInterface $request,
        private readonly SessionRepository $sessions,
        private readonly ClientRepository $clients
    ) {
    }

    /**
     * Returns the details, or null when the order was not placed through agentic checkout.
     *
     * @return array{client_name: string, client_revoked: bool, session_id: string}|null
     */
    public function getDetails(): ?array
    {
        $orderId = (int)$this->request->getParam('order_id');
        $session = $orderId > 0 ? $this->sessions->findByOrderId($orderId) : null;
        if ($session === null) {
            return null;
        }
        $client = $this->clients->findById((int)$session['client_id']);

        return [
            'client_name' => (string)($client['name'] ?? ''),
            'client_revoked' => $client !== null && !(int)$client['is_active'],
            'session_id' => (string)$session['public_id'],
        ];
    }
}
