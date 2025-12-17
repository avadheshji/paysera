<?php

namespace App\Controller;

use App\Dto\TransferRequest;
use App\Entity\Account;
use App\Repository\AccountRepository;
use App\Service\TransferService;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class TransferController extends AbstractController
{
    public function __construct(
        private readonly TransferService $transferService,
        private readonly ValidatorInterface $validator,
        private readonly LoggerInterface $logger,
        private readonly AccountRepository $accounts
    ) {
    }

    #[Route('/api/transfers', name: 'transfer_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        try {
            $payload = json_decode($request->getContent() ?: '{}', true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $this->json(['error' => 'Invalid JSON payload'], JsonResponse::HTTP_BAD_REQUEST);
        }

        $dto = new TransferRequest(
            fromAccount: $payload['from_account'] ?? '',
            toAccount: $payload['to_account'] ?? '',
            amount: (string) ($payload['amount'] ?? '')
        );

        $violations = $this->validator->validate($dto);
        if (count($violations) > 0) {
            $errors = [];
            foreach ($violations as $violation) {
                $errors[] = $violation->getPropertyPath() . ': ' . $violation->getMessage();
            }
            return $this->json(['errors' => $errors], JsonResponse::HTTP_BAD_REQUEST);
        }

        try {
            $response = $this->transferService->transfer($dto);
        } catch (\InvalidArgumentException $e) {
            return $this->json(['error' => $e->getMessage()], JsonResponse::HTTP_BAD_REQUEST);
        } catch (\RuntimeException $e) {
            return $this->json(['error' => $e->getMessage()], JsonResponse::HTTP_CONFLICT);
        } catch (\Throwable $e) {
            $this->logger->error('Transfer failed', ['exception' => $e]);
            return $this->json(['error' => 'Internal error'], JsonResponse::HTTP_INTERNAL_SERVER_ERROR);
        }

        return $this->json([
            'reference' => $response->reference,
            'from_account' => $response->fromAccount,
            'to_account' => $response->toAccount,
            'amount_cents' => $response->amountCents,
            'status' => $response->status,
        ], JsonResponse::HTTP_CREATED);
    }

    #[Route('/api/accounts', name: 'account_create', methods: ['POST'])]
    public function createAccount(Request $request): JsonResponse
    {
        try {
            $payload = json_decode($request->getContent() ?: '{}', true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $this->json(['error' => 'Invalid JSON payload'], JsonResponse::HTTP_BAD_REQUEST);
        }

        $accountNumber = (string) ($payload['account_number'] ?? '');
        $initial = isset($payload['initial_balance']) ? (string) $payload['initial_balance'] : '0';

        if ($accountNumber === '') {
            return $this->json(['error' => 'account_number is required'], JsonResponse::HTTP_BAD_REQUEST);
        }

        if (!preg_match('/^[A-Za-z0-9\-_.]+$/', $accountNumber)) {
            return $this->json(['error' => 'account_number contains invalid characters'], JsonResponse::HTTP_BAD_REQUEST);
        }

        if (!preg_match('/^\d+(\.\d{1,2})?$/', $initial)) {
            return $this->json(['error' => 'initial_balance must be a positive number with up to 2 decimals'], JsonResponse::HTTP_BAD_REQUEST);
        }

        $existing = $this->accounts->findOneBy(['accountNumber' => $accountNumber]);
        if ($existing) {
            return $this->json(['error' => 'Account already exists'], JsonResponse::HTTP_CONFLICT);
        }

        $balanceCents = (int) round(((float) $initial) * 100);
        $account = new Account($accountNumber, $balanceCents);

        $em = $this->accounts->getEntityManager();
        $em->persist($account);
        $em->flush();

        return $this->json([
            'account_number' => $account->getAccountNumber(),
            'balance_cents' => $account->getBalance(),
        ], JsonResponse::HTTP_CREATED);
    }

    #[Route('/api/accounts/{accountNumber}', name: 'account_show', methods: ['GET'])]
    public function showAccount(string $accountNumber): JsonResponse
    {
        $account = $this->accounts->findOneBy(['accountNumber' => $accountNumber]);
        if (!$account) {
            return $this->json(['error' => 'Account not found'], JsonResponse::HTTP_NOT_FOUND);
        }

        return $this->json([
            'account_number' => $account->getAccountNumber(),
            'balance_cents' => $account->getBalance(),
        ]);
    }
}

