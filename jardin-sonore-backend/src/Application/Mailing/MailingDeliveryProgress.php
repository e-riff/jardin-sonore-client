<?php

declare(strict_types=1);

namespace App\Application\Mailing;

use DateTimeImmutable;

final readonly class MailingDeliveryProgress
{
    public function __construct(
        public int $total,
        public int $sent,
        public int $pending,
        public int $processing,
        public int $sending,
        public int $uncertain,
        public int $failed,
        public int $cancelled,
        public ?DateTimeImmutable $estimatedLastDispatchAt,
    ) {
    }

    public function sentPercent(): int
    {
        return 0 === $this->total ? 0 : (int) floor($this->sent * 100 / $this->total);
    }
}
