<?php

namespace App\Repository;

use App\Entity\Account;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
/**
 * @extends ServiceEntityRepository<Account>
 */
class AccountRepository extends ServiceEntityRepository
{

 private EntityManagerInterface $em;

    public function __construct(
        ManagerRegistry $registry,
        EntityManagerInterface $em
    ) {
        parent::__construct($registry, Account::class);
        $this->em = $em;
    }

    public function findOneByAccountNumberForUpdate(string $accountNumber): ?Account
    {
        $qb = $this->createQueryBuilder('a')
            ->andWhere('a.accountNumber = :acct')
            ->setParameter('acct', $accountNumber)
            ->setMaxResults(1);

        $query = $qb->getQuery();
        $query->setLockMode(LockMode::PESSIMISTIC_WRITE);

        return $query->getOneOrNullResult();
    }

    public function save(Account $account): void
    {
        $this->em->persist($account);
        $this->em->flush();
    }

    public function getEntityManager(): \Doctrine\ORM\EntityManagerInterface
    {
        return $this->em;
    }
}

