<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Test\Unit\Model\Session;

use FalconMedia\AgenticCheckout\Model\Session\StatusMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StatusMapperTest extends TestCase
{
    /**
     * @var StatusMapper $mapper
     */
    private StatusMapper $mapper;

    protected function setUp(): void
    {
        $this->mapper = new StatusMapper();
    }

    #[DataProvider('terminalStates')]
    public function testStoredTerminalStatesWin(string $state): void
    {
        $this->assertSame($state, $this->mapper->map($state, false, true, false, true, false));
    }

    public static function terminalStates(): array
    {
        return [['completed'], ['canceled'], ['in_progress']];
    }

    public function testOpenSessionWithoutItemsIsNotReady(): void
    {
        $this->assertSame(
            StatusMapper::STATUS_NOT_READY,
            $this->mapper->map('open', false, false, true, true, true)
        );
    }

    public function testBlockingMessagesMakeItNotReady(): void
    {
        $this->assertSame(
            StatusMapper::STATUS_NOT_READY,
            $this->mapper->map('open', true, true, true, true, true)
        );
    }

    public function testPhysicalCartNeedsAddressAndSelection(): void
    {
        $this->assertSame(
            StatusMapper::STATUS_NOT_READY,
            $this->mapper->map('open', true, false, false, true, false)
        );
        $this->assertSame(
            StatusMapper::STATUS_NOT_READY,
            $this->mapper->map('open', true, false, true, true, false)
        );
        $this->assertSame(
            StatusMapper::STATUS_READY,
            $this->mapper->map('open', true, false, true, true, true)
        );
    }

    public function testVirtualCartIsReadyWithoutShipping(): void
    {
        $this->assertSame(
            StatusMapper::STATUS_READY,
            $this->mapper->map('open', true, false, false, false, false)
        );
    }
}
