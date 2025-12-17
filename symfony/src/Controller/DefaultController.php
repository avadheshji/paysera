<?php
namespace App\Controller;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

class DefaultController
{
    #[Route('/', name: 'homepage', methods: ['GET'])]
    public function home(): JsonResponse
    {
        return new JsonResponse([
            'status' => 'OK',
            'message' => 'Finally Home Page availabe. Api is Running'
        ]);
    }
}
