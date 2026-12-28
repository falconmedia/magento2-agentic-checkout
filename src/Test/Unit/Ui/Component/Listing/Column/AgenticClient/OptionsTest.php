<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Test\Unit\Ui\Component\Listing\Column\AgenticClient;

use FalconMedia\AgenticCheckout\Model\Client\ClientRepository;
use FalconMedia\AgenticCheckout\Ui\Component\Listing\Column\AgenticClient\Options;
use PHPUnit\Framework\TestCase;

class OptionsTest extends TestCase
{
    public function testListsEveryClientAfterTheMatchAllEntry(): void
    {
        $clients = $this->createMock(ClientRepository::class);
        $clients->method('listAll')->willReturn([
            ['entity_id' => '1', 'name' => 'ChatGPT', 'is_active' => '1'],
            ['entity_id' => '2', 'name' => 'Old agent', 'is_active' => '0'],
        ]);

        $options = (new Options($clients))->toOptionArray();

        $this->assertSame(['any', '1', '2'], array_column($options, 'value'));
        $this->assertSame('ChatGPT', $options[1]['label']);
        $this->assertSame('Old agent', $options[2]['label']);
    }
}
