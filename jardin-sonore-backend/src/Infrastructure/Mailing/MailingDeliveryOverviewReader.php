<?php

declare(strict_types=1);

namespace App\Infrastructure\Mailing;

use App\Application\Mailing\MailingDeliveryEstimateCalculator;
use App\Application\Mailing\MailingDeliveryProgress;
use App\Domain\Model\Mailing\MailingCampaignStatus;
use DateInterval;
use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\Uuid;

final readonly class MailingDeliveryOverviewReader
{
    public function __construct(
        private Connection $connection,
        private MailingDeliveryEstimateCalculator $estimateCalculator,
        #[Autowire('%app.mailing.window_limit%')]
        private int $windowLimit,
        #[Autowire('%app.mailing.window_minutes%')]
        private int $windowMinutes,
        #[Autowire('%app.mailing.dispatch_batch_size%')]
        private int $dispatchBatchSize,
    ) {
    }

    /**
     * @param list<string> $campaignUuids
     *
     * @return array<string, MailingDeliveryProgress>
     */
    public function forCampaigns(array $campaignUuids): array
    {
        if ([] === $campaignUuids) {
            return [];
        }

        $rows = $this->connection->createQueryBuilder()
            ->select('campaign_uuid', 'status', 'COUNT(*) AS total')
            ->from('mailing_delivery_recipient')
            ->where('campaign_uuid IN (:campaignUuids)')
            ->groupBy('campaign_uuid', 'status')
            ->setParameter('campaignUuids', $campaignUuids, ArrayParameterType::STRING)
            ->executeQuery()
            ->fetchAllAssociative();
        $countsByCampaign = [];
        foreach ($rows as $row) {
            $countsByCampaign[(string) $row['campaign_uuid']][(string) $row['status']] = (int) $row['total'];
        }

        if ([] === $countsByCampaign) {
            return [];
        }

        $now = new DateTimeImmutable();
        $pendingByCampaign = $this->pendingByCampaign();
        $recentDispatches = $this->recentDispatches($now);
        $progressByCampaign = [];

        foreach ($countsByCampaign as $campaignUuid => $counts) {
            $progressByCampaign[$campaignUuid] = new MailingDeliveryProgress(
                total: array_sum($counts),
                sent: $counts['sent'] ?? 0,
                pending: $counts['pending'] ?? 0,
                processing: $counts['processing'] ?? 0,
                sending: $counts['sending'] ?? 0,
                uncertain: $counts['uncertain'] ?? 0,
                failed: $counts['failed'] ?? 0,
                cancelled: $counts['cancelled'] ?? 0,
                estimatedLastDispatchAt: isset($pendingByCampaign[$campaignUuid])
                    ? $this->estimateCalculator->estimate($now, $this->windowLimit, $this->windowMinutes, $this->dispatchBatchSize, $recentDispatches, $pendingByCampaign, $campaignUuid)
                    : null,
            );
        }

        return $progressByCampaign;
    }

    public function estimateForNewCampaign(int $recipientCount): ?DateTimeImmutable
    {
        if (0 >= $recipientCount) {
            return null;
        }

        $now = new DateTimeImmutable();
        $pendingByCampaign = $this->pendingByCampaign();
        $pendingByCampaign['new-campaign'] = $recipientCount;

        return $this->estimateCalculator->estimate(
            $now,
            $this->windowLimit,
            $this->windowMinutes,
            $this->dispatchBatchSize,
            $this->recentDispatches($now),
            $pendingByCampaign,
            'new-campaign',
        );
    }

    /** @return array<string, int> */
    private function pendingByCampaign(): array
    {
        $activeCampaigns = [];
        foreach ($this->connection->createQueryBuilder()
            ->select('uuid', 'status')
            ->from('mailing_campaign')
            ->where('status IN (:activeStatuses)')
            ->setParameter('activeStatuses', [MailingCampaignStatus::DELIVERY_QUEUED->value, MailingCampaignStatus::DELIVERY_SENDING->value, MailingCampaignStatus::DELIVERY_FAILED->value], ArrayParameterType::STRING)
            ->executeQuery()
            ->fetchAllAssociative() as $row) {
            $activeCampaigns[Uuid::fromBinary($row['uuid'])->toRfc4122()] = true;
        }

        $rows = $this->connection->createQueryBuilder()
            ->select('campaign_uuid', 'COUNT(*) AS total')
            ->from('mailing_delivery_recipient')
            ->where('status = :pending')
            ->groupBy('campaign_uuid')
            ->orderBy('MIN(queued_at)', 'ASC')
            ->addOrderBy('MIN(id)', 'ASC')
            ->setParameter('pending', 'pending')
            ->executeQuery()
            ->fetchAllAssociative();
        $pendingByCampaign = [];
        foreach ($rows as $row) {
            $campaignUuid = (string) $row['campaign_uuid'];
            if (isset($activeCampaigns[$campaignUuid])) {
                $pendingByCampaign[$campaignUuid] = (int) $row['total'];
            }
        }

        return $pendingByCampaign;
    }

    /** @return list<DateTimeImmutable> */
    private function recentDispatches(DateTimeImmutable $now): array
    {
        $since = $now->sub(new DateInterval('PT' . max(1, $this->windowMinutes) . 'M'));
        $timestamps = $this->connection->createQueryBuilder()
            ->select('dispatched_at')
            ->from('mailing_delivery_recipient')
            ->where('dispatched_at >= :since')
            ->setParameter('since', $since->format('Y-m-d H:i:s'))
            ->executeQuery()
            ->fetchFirstColumn();

        return array_map(static fn (string $timestamp): DateTimeImmutable => new DateTimeImmutable($timestamp), $timestamps);
    }
}
