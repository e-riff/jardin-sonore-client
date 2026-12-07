<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Mailing;

use App\Application\Mailing\MailingDeliveryEstimateCalculator;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class MailingDeliveryEstimateCalculatorTest extends TestCase
{
    #[Test]
    public function itWaitsForAnOccupiedRollingWindow(): void
    {
        $now = new DateTimeImmutable('2026-12-07 10:00:30');

        $estimate = (new MailingDeliveryEstimateCalculator())->estimate(
            $now, 1, 60, 1,
            [new DateTimeImmutable('2026-12-07 09:30:00')],
            ['campaign' => 2],
            'campaign',
        );

        self::assertEquals(new DateTimeImmutable('2026-12-07 11:32:00'), $estimate);
    }

    #[Test]
    public function itAccountsForBatchSizeAndOtherCampaigns(): void
    {
        $estimate = (new MailingDeliveryEstimateCalculator())->estimate(
            new DateTimeImmutable('2026-12-07 10:00:30'), 4, 60, 2, [],
            ['earlier' => 3, 'campaign' => 3],
            'campaign',
        );

        self::assertEquals(new DateTimeImmutable('2026-12-07 11:02:00'), $estimate);
    }

    #[Test]
    public function itReturnsNoDateWhenTheCampaignHasNoPendingRecipients(): void
    {
        self::assertNull((new MailingDeliveryEstimateCalculator())->estimate(
            new DateTimeImmutable('2026-12-07 10:00:30'), 1, 60, 1, [], ['campaign' => 0], 'campaign',
        ));
    }

    #[Test]
    public function itUsesTheSameMinimumConfigurationAsTheDispatcher(): void
    {
        $estimate = (new MailingDeliveryEstimateCalculator())->estimate(
            new DateTimeImmutable('2026-12-07 10:00:30'), 0, 0, 0, [], ['campaign' => 1], 'campaign',
        );

        self::assertEquals(new DateTimeImmutable('2026-12-07 10:01:00'), $estimate);
    }
}
