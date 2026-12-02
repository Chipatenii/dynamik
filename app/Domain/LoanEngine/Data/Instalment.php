<?php

declare(strict_types=1);

namespace App\Domain\LoanEngine\Data;

use Brick\Money\Money;
use Carbon\CarbonImmutable;

final readonly class Instalment
{
    public function __construct(
        public int $number,
        public CarbonImmutable $dueDate,
        public Money $amount,
    ) {}
}
