<?php

declare(strict_types=1);

namespace App\Command;

use App\Identity\PhoneNumber;
use App\Notification\NotificationTransport;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:messaging:test', description: 'Envoie un SMS ou un e-mail de test avec la configuration réelle')]
final class TestMessagingCommand extends Command
{
    public function __construct(private readonly NotificationTransport $transport)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('recipient', InputArgument::REQUIRED, 'Numéro au format international ou adresse e-mail')
            ->addOption('channel', null, InputOption::VALUE_REQUIRED, 'sms ou email', 'sms')
            ->addOption('subject', null, InputOption::VALUE_REQUIRED, 'Sujet (e-mail)', 'Test de la plateforme')
            ->addOption('body', null, InputOption::VALUE_REQUIRED, 'Texte du message', 'Ceci est un message de test de la plateforme.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $channel = (string) $input->getOption('channel');
        $recipient = trim((string) $input->getArgument('recipient'));
        if (!in_array($channel, ['sms', 'email'], true)) {
            $output->writeln('<error>Choisis --channel=sms ou --channel=email.</error>');

            return Command::FAILURE;
        }

        if ($channel === 'sms') {
            try {
                $recipient = PhoneNumber::normalize($recipient);
            } catch (\InvalidArgumentException $exception) {
                $output->writeln('<error>'.$exception->getMessage().'</error>');

                return Command::FAILURE;
            }
        } elseif (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            $output->writeln('<error>Adresse e-mail invalide.</error>');

            return Command::FAILURE;
        }

        try {
            $this->transport->send([
                'channel' => $channel,
                'recipient' => $recipient,
                'subject' => (string) $input->getOption('subject'),
                'body' => (string) $input->getOption('body'),
            ], force: true);
        } catch (\RuntimeException $exception) {
            $output->writeln('<error>'.$exception->getMessage().'</error>');

            return Command::FAILURE;
        }

        $output->writeln(sprintf('<info>Message de test envoyé à %s par %s.</info>', $recipient, $channel));

        return Command::SUCCESS;
    }
}
