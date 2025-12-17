<?php

namespace App\Command;

use App\Entity\Account;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:seed:accounts',
    description: 'Seed demo accounts with initial balances (cents)',
)]
class SeedAccountsCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $repo = $this->em->getRepository(Account::class);

        $seeds = [
            ['ACC-001', 100_000],
            ['ACC-002', 50_000],
            ['ACC-003', 25_000],
        ];

        foreach ($seeds as [$number, $balance]) {
            $existing = $repo->findOneBy(['accountNumber' => $number]);
            if ($existing) {
                $output->writeln("Skip existing {$number}");
                continue;
            }
            $account = new Account($number, $balance);
            $this->em->persist($account);
            $output->writeln("Created {$number} with balance {$balance} cents");
        }

        $this->em->flush();
        $output->writeln('Seeding complete.');

        return Command::SUCCESS;
    }
}

