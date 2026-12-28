<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Test\Unit\ViewModel\Adminhtml;

use FalconMedia\AgenticCheckout\Model\Client\ClientRepository;
use FalconMedia\AgenticCheckout\Model\Session\SessionRepository;
use FalconMedia\AgenticCheckout\ViewModel\Adminhtml\OrderAgenticCheckout;
use Magento\Framework\App\RequestInterface;
use PHPUnit\Framework\TestCase;

class OrderAgenticCheckoutTest extends TestCase
{
    public function testRegularOrderHasNoDetails(): void
    {
        $this->assertNull($this->viewModel(null, null)->getDetails());
    }

    public function testAgenticOrderShowsClientAndSession(): void
    {
        $details = $this->viewModel(
            ['client_id' => '3', 'public_id' => 'cs_abc'],
            ['name' => 'ChatGPT', 'is_active' => '1']
        )->getDetails();

        $this->assertSame(
            ['client_name' => 'ChatGPT', 'client_revoked' => false, 'session_id' => 'cs_abc'],
            $details
        );
    }

    public function testRevokedClientIsMarked(): void
    {
        $details = $this->viewModel(
            ['client_id' => '3', 'public_id' => 'cs_abc'],
            ['name' => 'ChatGPT', 'is_active' => '0']
        )->getDetails();

        $this->assertTrue($details['client_revoked']);
    }

    private function viewModel(?array $session, ?array $client): OrderAgenticCheckout
    {
        $request = $this->createMock(RequestInterface::class);
        $request->method('getParam')->with('order_id')->willReturn('10');
        $sessions = $this->createMock(SessionRepository::class);
        $sessions->method('findByOrderId')->with(10)->willReturn($session);
        $clients = $this->createMock(ClientRepository::class);
        $clients->method('findById')->with(3)->willReturn($client);

        return new OrderAgenticCheckout($request, $sessions, $clients);
    }
}
