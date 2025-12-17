<?php
namespace App\Controller;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

class HealthController
{
    #[Route('/health', name: 'health_check', methods: ['GET'])]
    public function home(): JsonResponse
    {
        return new JsonResponse([
            'status' => 'OK',
            'message' => 'Symfony API Running'
        ]);
    }
}
