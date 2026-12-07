<?php

declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Mailing;

use App\Application\Mailing\MailingDeliveryEstimateCalculator;
use App\Domain\Model\Mailing\MailingCampaign;
use App\Domain\Model\Mailing\MailingCampaignType;
use App\Domain\Model\Mailing\NewsletterAudienceFilter;
use App\Domain\Repository\MailingCampaignRepositoryInterface;
use App\Infrastructure\Mailing\MailingDeliveryOverviewReader;
use App\Kernel;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class MailingDeliveryOverviewReaderTest extends KernelTestCase
{
    private Connection $connection;

    protected static function getKernelClass(): string
    {
        return Kernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel(['environment' => 'test']);
        $this->connection = self::getContainer()->get(Connection::class);
        self::assertStringEndsWith('_test', (string) $this->connection->getDatabase());
        $this->connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        parent::tearDown();
    }

    #[Test]
    public function itCountsActualSentMessagesAndKeepsUncertainMessagesSeparate(): void
    {
        $campaign = new MailingCampaign('Progress test', 'Subject', 'Title', 'Message', 'default', new NewsletterAudienceFilter(includeFreeSubscribers: true), campaignType: MailingCampaignType::NEWSLETTER);
        self::getContainer()->get(MailingCampaignRepositoryInterface::class)->save($campaign);
        $campaignUuid = $campaign->getUuid()->toRfc4122();

        foreach (['sent', 'pending', 'uncertain'] as $index => $status) {
            $this->connection->insert('mailing_delivery_recipient', [
                'campaign_uuid' => $campaignUuid,
                'email_address' => "progress{$index}@example.test",
                'unsubscribe_token' => str_repeat((string) $index, 64),
                'status' => $status,
                'queued_at' => '2026-12-07 10:00:00',
                'updated_at' => '2026-12-07 10:00:00',
            ]);
        }

        $progress = (new MailingDeliveryOverviewReader($this->connection, new MailingDeliveryEstimateCalculator(), 1, 60, 1))->forCampaigns([$campaignUuid])[$campaignUuid];

        self::assertSame(3, $progress->total);
        self::assertSame(1, $progress->sent);
        self::assertSame(1, $progress->pending);
        self::assertSame(1, $progress->uncertain);
        self::assertSame(33, $progress->sentPercent());
        self::assertNull($progress->estimatedLastDispatchAt);

        $campaign->markDeliverySending();
        self::getContainer()->get(MailingCampaignRepositoryInterface::class)->save($campaign);
        $activeProgress = (new MailingDeliveryOverviewReader($this->connection, new MailingDeliveryEstimateCalculator(), 1, 60, 1))->forCampaigns([$campaignUuid])[$campaignUuid];
        self::assertNotNull($activeProgress->estimatedLastDispatchAt);

        $campaign->markDeliveryStopped();
        self::getContainer()->get(MailingCampaignRepositoryInterface::class)->save($campaign);
        $stoppedProgress = (new MailingDeliveryOverviewReader($this->connection, new MailingDeliveryEstimateCalculator(), 1, 60, 1))->forCampaigns([$campaignUuid])[$campaignUuid];
        self::assertNull($stoppedProgress->estimatedLastDispatchAt);
    }

    #[Test]
    public function itEstimatesTheLastWaveBeforeARealSend(): void
    {
        $now = new DateTimeImmutable();
        $estimate = (new MailingDeliveryOverviewReader($this->connection, new MailingDeliveryEstimateCalculator(), 1, 60, 1))->estimateForNewCampaign(2);

        self::assertNotNull($estimate);
        self::assertGreaterThan($now, $estimate);
    }
}
