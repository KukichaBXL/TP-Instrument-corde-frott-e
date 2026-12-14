<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\ContactRequestRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:contact:purge', description: 'Supprime les messages de contact plus anciens que la durée de conservation.')]
final class PurgeContactRequestsCommand extends Command
{
    public function __construct(
        private readonly ContactRequestRepository $repository,
        #[Autowire('%app.contact_retention_months%')] private readonly int $retentionMonths,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Compte les messages concernés sans rien supprimer.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $limit = new \DateTimeImmutable(\sprintf('-%d months', $this->retentionMonths));

        if ($input->getOption('dry-run')) {
            $io->success(\sprintf('%d message(s) de contact seraient supprimés (antérieurs au %s).', $this->repository->countOlderThan($limit), $limit->format('d/m/Y')));

            return Command::SUCCESS;
        }

        $io->success(\sprintf('%d message(s) de contact supprimés (antérieurs au %s).', $this->repository->deleteOlderThan($limit), $limit->format('d/m/Y')));

        return Command::SUCCESS;
    }
}
