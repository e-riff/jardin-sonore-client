<?php

declare(strict_types=1);

namespace App\Infrastructure\Mailing;

use App\Application\Mailing\MailingCampaignIndexReaderInterface;
use App\Application\Mailing\MailingCampaignSummary;
use App\Domain\Model\Mailing\MailingCampaignStatus;
use App\Domain\Model\Mailing\MailingCampaignType;
use App\Infrastructure\Doctrine\Mapper\NewsletterAudienceFilterArrayMapper;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\Uid\Uuid;

#[AsAlias(MailingCampaignIndexReaderInterface::class)]
final readonly class DoctrineMailingCampaignIndexReader implements MailingCampaignIndexReaderInterface
{
    public function __construct(
        private Connection $connection,
        private NewsletterAudienceFilterArrayMapper $audienceFilterMapper,
    ) {
    }

    public function findAll(): array
    {
        $rows = $this->connection->createQueryBuilder()
            ->select('uuid', 'campaign_type', 'internal_title', 'email_subject', 'status', 'updated_at', 'audience_filter')
            ->from('mailing_campaign')
            ->orderBy('created_at', 'DESC')
            ->addOrderBy('id', 'DESC')
            ->executeQuery()
            ->fetchAllAssociative();
        $summaries = [];

        foreach ($rows as $row) {
            $status = MailingCampaignStatus::from((string) $row['status']);
            $campaignType = null === $row['campaign_type'] ? null : MailingCampaignType::from((string) $row['campaign_type']);
            $audienceFilter = json_decode((string) $row['audience_filter'], true, flags: JSON_THROW_ON_ERROR);
            $deliveryStarted = in_array($status, [MailingCampaignStatus::DELIVERY_QUEUED, MailingCampaignStatus::DELIVERY_SENDING, MailingCampaignStatus::DELIVERY_STOPPED, MailingCampaignStatus::DELIVERY_SENT, MailingCampaignStatus::DELIVERY_FAILED], true);

            $summaries[] = new MailingCampaignSummary(
                uuid: Uuid::fromBinary($row['uuid']),
                internalTitle: (string) $row['internal_title'],
                emailSubject: (string) $row['email_subject'],
                status: $status,
                updatedAt: new DateTimeImmutable((string) $row['updated_at']),
                hasAudienceCriteria: $this->audienceFilterMapper->toDomain($audienceFilter)->hasActiveCriteria(),
                audienceRecipientCount: null,
                isEditable: !$deliveryStarted,
                canStopDelivery: in_array($status, [MailingCampaignStatus::DELIVERY_QUEUED, MailingCampaignStatus::DELIVERY_SENDING, MailingCampaignStatus::DELIVERY_FAILED], true),
                canBeDeleted: (MailingCampaignType::OUTREACH !== $campaignType || !$deliveryStarted) && !in_array($status, [MailingCampaignStatus::DELIVERY_QUEUED, MailingCampaignStatus::DELIVERY_SENDING], true),
                canExtendAudience: in_array($status, [MailingCampaignStatus::DELIVERY_SENT, MailingCampaignStatus::DELIVERY_STOPPED, MailingCampaignStatus::DELIVERY_FAILED], true),
                campaignType: $campaignType,
            );
        }

        return $summaries;
    }
}
