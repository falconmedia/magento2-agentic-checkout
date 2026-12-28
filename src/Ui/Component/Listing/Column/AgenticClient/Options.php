<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Ui\Component\Listing\Column\AgenticClient;

use FalconMedia\AgenticCheckout\Model\Client\ClientRepository;
use Magento\Framework\Data\OptionSourceInterface;

/**
 * API clients for the order grid, revoked ones included, with an entry that matches every client.
 */
class Options implements OptionSourceInterface
{
    public const ANY = 'any';

    /**
     * Initializes dependencies.
     *
     * @param ClientRepository $clients
     */
    public function __construct(private readonly ClientRepository $clients)
    {
    }

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        $options = [['value' => self::ANY, 'label' => __('All agentic orders')]];
        foreach ($this->clients->listAll() as $client) {
            $options[] = ['value' => (string)$client['entity_id'], 'label' => (string)$client['name']];
        }

        return $options;
    }
}
