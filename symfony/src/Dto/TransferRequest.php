<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

class TransferRequest
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 64)]
    public string $fromAccount;

    #[Assert\NotBlank]
    #[Assert\Length(max: 64)]
    public string $toAccount;

    #[Assert\NotBlank]
    #[Assert\Regex(pattern: '/^\d+(\.\d{1,2})?$/', message: 'Amount must be a positive number with up to 2 decimals')]
    public string $amount;

    public function __construct(string $fromAccount = '', string $toAccount = '', string $amount = '')
    {
        $this->fromAccount = $fromAccount;
        $this->toAccount = $toAccount;
        $this->amount = $amount;
    }
}

