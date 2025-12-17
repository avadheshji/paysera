<?php

namespace App\Dto;

class TransferResponse
{
    public function __construct(
        public readonly string $reference,
        public readonly string $fromAccount,
        public readonly string $toAccount,
        public readonly int $amountCents,
        public readonly string $status
    ) {
    }
}

