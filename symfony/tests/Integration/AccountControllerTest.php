<?php

namespace App\Tests\Integration;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class AccountControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $this->client = static::createClient();
    }

    public function testCreateAndShowAccount(): void
    {
        $payload = [
            'account_number' => 'TEST-001',
            'initial_balance' => '25.50',
        ];

        $this->client->jsonRequest('POST', '/api/accounts', $payload);
        $response = $this->client->getResponse();

        self::assertSame(201, $response->getStatusCode());
        $data = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('TEST-001', $data['account_number']);
        self::assertSame(2550, $data['balance_cents']);

        $this->client->request('GET', '/api/accounts/TEST-001');
        $response = $this->client->getResponse();

        self::assertSame(200, $response->getStatusCode());
        $data = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('TEST-001', $data['account_number']);
        self::assertSame(2550, $data['balance_cents']);
    }
}


