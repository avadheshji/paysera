<?php

namespace App\Tests\Unit;

use App\Dto\TransferRequest;
use App\Entity\Account;
use App\Entity\Transfer;
use App\Repository\AccountRepository;
use App\Repository\TransferRepository;
use App\Service\RedisLockManager;
use App\Service\TransferService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class TransferServiceTest extends TestCase
{
    public function testTransferMovesFundsAndRecordsTransfer(): void
    {
        $from = new Account('A1', 10_000);
        $to = new Account('A2', 5_000);

        $accounts = $this->createMock(AccountRepository::class);
        $accounts
            ->method('findOneByAccountNumberForUpdate')
            ->willReturnCallback(function (string $accountNumber) use ($from, $to) {
                return match ($accountNumber) {
                    'A1' => $from,
                    'A2' => $to,
                    default => null,
                };
            });

        $lock = $this->createMock(RedisLockManager::class);
        $lock->method('acquire')->willReturn('tok');
        $lock->expects($this->once())->method('release')->with($this->anything(), 'tok');

        $logger = $this->createMock(LoggerInterface::class);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('wrapInTransaction')->willReturnCallback(fn(callable $fn) => $fn());
        $em->expects($this->once())->method('persist')->with($this->isInstanceOf(Transfer::class));
        $em->expects($this->once())->method('flush');

        $transfers = $this->createMock(TransferRepository::class);

        $service = new TransferService($em, $accounts, $transfers, $lock, $logger);

        $response = $service->transfer(new TransferRequest('A1', 'A2', '50.00'));

        $this->assertSame(5_000, $from->getBalance());
        $this->assertSame(10_000, $to->getBalance());
        $this->assertSame('A1', $response->fromAccount);
        $this->assertSame('A2', $response->toAccount);
        $this->assertSame(5_000, $response->amountCents);
        $this->assertNotEmpty($response->reference);
    }
}

