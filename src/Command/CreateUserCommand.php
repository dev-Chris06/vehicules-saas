<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\User;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name: 'app:user:create', description: 'Créer un compte utilisateur depuis la console')]
final class CreateUserCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('nom', InputArgument::REQUIRED)
            ->addOption('email', null, InputOption::VALUE_REQUIRED)
            ->addOption('telephone', null, InputOption::VALUE_REQUIRED, 'Numéro béninois à 10 chiffres ou format international')
            ->addOption('administrateur', null, InputOption::VALUE_NONE, 'Accorder le rôle administrateur plateforme');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (!$input->isInteractive()) {
            $io->error('La commande doit être lancée en mode interactif pour saisir le mot de passe.');

            return Command::INVALID;
        }

        try {
            $user = new User(
                trim($input->getArgument('nom')),
                '',
                $input->getOption('email'),
                $input->getOption('telephone'),
                $input->getOption('administrateur'),
            );
        } catch (\InvalidArgumentException $exception) {
            $io->error($exception->getMessage());

            return Command::INVALID;
        }

        $question = (new Question('Mot de passe', null))
            ->setHidden(true)
            ->setHiddenFallback(false);
        $password = $io->askQuestion($question);
        if (!is_string($password) || mb_strlen($password) < 12 || strlen($password) > 72) {
            $io->error('Le mot de passe doit contenir au moins 12 caractères et occuper au plus 72 octets.');

            return Command::INVALID;
        }

        $confirmation = (new Question('Confirmer le mot de passe'))
            ->setHidden(true)
            ->setHiddenFallback(false);
        if ($io->askQuestion($confirmation) !== $password) {
            $io->error('Les deux mots de passe doivent être identiques.');

            return Command::INVALID;
        }

        $user->replacePasswordHash($this->passwordHasher->hashPassword($user, $password));
        $this->entityManager->persist($user);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            $io->error('Un compte utilise déjà cette adresse e-mail ou ce téléphone.');

            return Command::FAILURE;
        }

        $io->success('Le compte a été créé.');

        return Command::SUCCESS;
    }
}
