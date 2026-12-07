<?php

declare(strict_types=1);

namespace App\Tests\Integration\Application\Mailing;

use App\Application\Mailing\ListMailingCampaigns;
use App\Domain\Model\Mailing\MailingCampaign;
use App\Domain\Model\Mailing\MailingCampaignType;
use App\Domain\Model\Mailing\NewsletterAudienceFilter;
use App\Domain\Repository\MailingCampaignRepositoryInterface;
use App\Kernel;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ListMailingCampaignsTest extends KernelTestCase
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
    public function itReturnsAConfiguredAudienceWithoutResolvingEveryDraft(): void
    {
        $campaign = new MailingCampaign(
            internalTitle: 'Index projection test',
            emailSubject: 'Test subject',
            publicTitle: 'Test title',
            mainText: 'Test message',
            templateKey: 'default',
            audienceFilter: new NewsletterAudienceFilter(includeFreeSubscribers: true),
            campaignType: MailingCampaignType::NEWSLETTER,
        );
        self::getContainer()->get(MailingCampaignRepositoryInterface::class)->save($campaign);
        $debugDataHolder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(DebugDataHolder::class, $debugDataHolder);
        $debugDataHolder->reset();

        $summaries = (self::getContainer()->get(ListMailingCampaigns::class))();
        $matching = array_values(array_filter($summaries, static fn ($summary): bool => $summary->uuid->equals($campaign->getUuid())));

        self::assertCount(1, $matching);
        self::assertSame('Index projection test', $matching[0]->internalTitle);
        self::assertTrue($matching[0]->hasAudienceCriteria);
        self::assertNull($matching[0]->audienceRecipientCount);
        $queries = array_merge(...array_values($debugDataHolder->getData()));
        self::assertCount(1, $queries, 'The index reader must use one query, regardless of the number of campaigns.');
    }
}
