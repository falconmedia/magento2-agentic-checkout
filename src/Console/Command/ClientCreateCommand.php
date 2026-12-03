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
 * Creates an API client and prints its credentials once.
 */
class ClientCreateCommand extends Command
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
        $this->setName('falconmedia:agentic:client:create')
            ->setDescription('Create an agentic checkout API client')
            ->addArgument('name', InputArgument::REQUIRED, 'Display name of the client');
    }

    /**
     * @inheritdoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $client = $this->clients->create((string)$input->getArgument('name'));
        $output->writeln('Client ID:        ' . $client['id']);
        $output->writeln('API key:          ' . $client['api_key']);
        $output->writeln('Signing secret:   ' . $client['signing_secret']);
        $output->writeln('<comment>Store both values now. They cannot be shown again.</comment>');

        return Command::SUCCESS;
    }
}
