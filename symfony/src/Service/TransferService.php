<?php

namespace App\Service;

use App\Dto\TransferRequest;
use App\Dto\TransferResponse;
use App\Entity\Account;
use App\Entity\Transfer;
use App\Repository\AccountRepository;
use App\Repository\TransferRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

class TransferService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AccountRepository $accounts,
        private readonly TransferRepository $transfers,
        private readonly RedisLockManager $lockManager,
        private readonly LoggerInterface $logger
    ) {
    }

    public function transfer(TransferRequest $request): TransferResponse
    {
        if ($request->fromAccount === $request->toAccount) {
            throw new \InvalidArgumentException('Source and destination must differ');
        }

        $amountCents = $this->normalizeAmount($request->amount);
        if ($amountCents <= 0) {
            throw new \InvalidArgumentException('Amount must be positive');
        }

        $lockKey = $this->lockKey($request->fromAccount, $request->toAccount);
        $lockToken = $this->lockManager->acquire($lockKey);
print_r($amountCents);exit();

        try {
            $result = $this->em->wrapInTransaction(function () use ($request, $amountCents) {
                /** @var Account|null $from */
                $from = $this->accounts->findOneByAccountNumberForUpdate($request->fromAccount);
                /** @var Account|null $to */
                $to = $this->accounts->findOneByAccountNumberForUpdate($request->toAccount);

                if (!$from || !$to) {
                    throw new \InvalidArgumentException('Account not found');
                }

                if ($from->getBalance() < $amountCents) {
                    throw new \RuntimeException('Insufficient funds');
                }

                $from->decreaseBalance($amountCents);
                $to->increaseBalance($amountCents);

                $transfer = new Transfer(
                    reference: $this->newReference(),
                    fromAccount: $from,
                    toAccount: $to,
                    amount: $amountCents,
                    status: 'completed'
                );

                $this->em->persist($transfer);
                $this->em->flush();

                return $transfer;
            });
        } finally {
            $this->lockManager->release($lockKey, $lockToken);
        }

        $this->logger->info('Transfer completed', [
            'reference' => $result->getReference(),
            'from' => $request->fromAccount,
            'to' => $request->toAccount,
            'amount_cents' => $amountCents,
        ]);

        return new TransferResponse(
            reference: $result->getReference(),
            fromAccount: $request->fromAccount,
            toAccount: $request->toAccount,
            amountCents: $amountCents,
            status: 'completed'
        );
    }

    private function lockKey(string $from, string $to): string
    {
        $ordered = [$from, $to];
        sort($ordered, SORT_STRING);
        return 'lock:transfer:' . implode(':', $ordered);
    }

    private function newReference(): string
    {
        return 'tr_' . bin2hex(random_bytes(8));
    }

    /**
     * Avadhesh : Todo
     * 
     * ((float) $amount) * 100  : find some alternate solution
     */
    private function normalizeAmount(string $amount): int
    {
        if (!preg_match('/^\d+(\.\d{1,2})?$/', $amount)) {
            throw new \InvalidArgumentException('Amount must be numeric with max 2 decimals');
        }

        return (int) round(((float) $amount) * 100);
    }
}

