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
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Revokes an API client so its key stops working.
 */
class ClientRevokeCommand extends Command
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
        $this->setName('falconmedia:agentic:client:revoke')
            ->setDescription('Revoke an agentic checkout API client')
            ->addArgument('id', InputArgument::REQUIRED, 'Client ID');
    }

    /**
     * @inheritdoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->clients->revoke((int)$input->getArgument('id'))) {
            $output->writeln('<error>No active client with that ID.</error>');

            return Command::FAILURE;
        }
        $output->writeln('Client revoked.');

        return Command::SUCCESS;
    }
}
