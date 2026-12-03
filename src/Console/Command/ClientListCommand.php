<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Console\Command;

use FalconMedia\AgenticCheckout\Model\Client\ClientRepository;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Lists API clients without any secret material.
 */
class ClientListCommand extends Command
{
    /**
     * Initializes dependencies.
     *
     * @param ClientRepository $clients
     * @param string|null $name
     */
    public function __construct(private readonly ClientRepository $clients, ?string $name = null)
    {
        parent::__construct($name);
    }

    /**
     * @inheritdoc
     */
    protected function configure(): void
    {
        $this->setName('falconmedia:agentic:client:list')->setDescription('List agentic checkout API clients');
    }

    /**
     * @inheritdoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $table = new Table($output);
        $table->setHeaders(['ID', 'Name', 'Key prefix', 'Active', 'Created', 'Revoked']);
        foreach ($this->clients->listAll() as $row) {
            $table->addRow([
                $row['entity_id'], $row['name'], $row['key_prefix'], $row['is_active'] ? 'yes' : 'no',
                $row['created_at'], $row['revoked_at'] ?? '',
            ]);
        }
        $table->render();

        return Command::SUCCESS;
    }
}
