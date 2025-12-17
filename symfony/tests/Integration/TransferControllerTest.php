<?php

namespace App\Tests\Integration;

use App\Entity\Account;
use App\Service\RedisLockManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class TransferControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $this->client = static::createClient();

        $container = static::getContainer();
        $em = $container->get(EntityManagerInterface::class);

        // override lock manager to avoid Redis dependency during tests
        $container->set(RedisLockManager::class, new class() extends RedisLockManager {
            public function __construct() {}
            public function acquire(string $key): string { return 'test'; }
            public function release(string $key, string $token): void {}
        });

        $schemaTool = new SchemaTool($em);
        $metadata = $em->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropDatabase();
        $schemaTool->createSchema($metadata);

        $em->persist(new Account('ACC-001', 20_000));
        $em->persist(new Account('ACC-002', 1_000));
        $em->flush();
    }

    public function testTransferEndpoint(): void
    {
        $payload = [
            'from_account' => 'ACC-001',
            'to_account' => 'ACC-002',
            'amount' => '10.00',
        ];
        $this->client->jsonRequest('POST', '/api/transfers', $payload);
        $response = $this->client->getResponse();

        self::assertSame(201, $response->getStatusCode());
        $data = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('ACC-001', $data['from_account']);
        self::assertSame('ACC-002', $data['to_account']);
        self::assertSame(1000, $data['amount_cents']);
        self::assertNotEmpty($data['reference']);
    }
}

