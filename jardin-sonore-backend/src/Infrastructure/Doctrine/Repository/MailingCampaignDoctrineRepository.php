<?php

declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Repository;

use App\Domain\Model\Mailing\MailingCampaign;
use App\Domain\Model\Mailing\MailingCampaignStatus;
use App\Domain\Repository\MailingCampaignRepositoryInterface;
use App\Infrastructure\Doctrine\Entity\MailingCampaignEntity;
use App\Infrastructure\Doctrine\Mapper\MailingCampaignMapper;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\ParameterType;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<MailingCampaignEntity>
 */
final class MailingCampaignDoctrineRepository extends ServiceEntityRepository implements MailingCampaignRepositoryInterface
{
    public function transitionDeliveryStatus(Uuid $uuid, array $expectedStatuses, MailingCampaignStatus $newStatus): bool
    {
        if ([] === $expectedStatuses) {
            return false;
        }

        return 0 < $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE mailing_campaign SET status = ?, updated_at = ? WHERE uuid = ? AND status IN (?)',
            [$newStatus->value, (new DateTimeImmutable())->format('Y-m-d H:i:s'), $uuid->toBinary(), array_map(static fn (MailingCampaignStatus $status): string => $status->value, $expectedStatuses)],
            [ParameterType::STRING, ParameterType::STRING, ParameterType::BINARY, ArrayParameterType::STRING],
        );
    }

    public function __construct(
        ManagerRegistry $managerRegistry,
        private readonly MailingCampaignMapper $mailingCampaignMapper,
    ) {
        parent::__construct($managerRegistry, MailingCampaignEntity::class);
    }

    public function findFreshByUuid(Uuid $uuid): ?MailingCampaign
    {
        $entity = $this->findOneBy(['uuid' => $uuid]);
        if (!$entity instanceof MailingCampaignEntity) {
            return null;
        }
        $this->getEntityManager()->refresh($entity);

        return $this->mailingCampaignMapper->toDomain($entity);
    }

    public function findForDeliveryDispatch(Uuid $uuid): ?MailingCampaign
    {
        $entity = $this->findOneBy(['uuid' => $uuid]);
        if (!$entity instanceof MailingCampaignEntity) {
            return null;
        }
        $this->getEntityManager()->refresh($entity, LockMode::PESSIMISTIC_WRITE);

        return $this->mailingCampaignMapper->toDomain($entity);
    }

    public function findByUuid(Uuid $uuid): ?MailingCampaign
    {
        $mailingCampaignEntity = $this->findOneBy(['uuid' => $uuid]);

        return $mailingCampaignEntity instanceof MailingCampaignEntity ? $this->mailingCampaignMapper->toDomain($mailingCampaignEntity) : null;
    }

    public function findAllOrderedByCreatedAtDesc(): array
    {
        $mailingCampaignEntities = $this->findBy([], [
            'createdAt' => 'DESC',
            'id' => 'DESC',
        ]);

        $mailingCampaigns = [];

        foreach ($mailingCampaignEntities as $mailingCampaignEntity) {
            $mailingCampaigns[] = $this->mailingCampaignMapper->toDomain($mailingCampaignEntity);
        }

        return $mailingCampaigns;
    }

    public function save(MailingCampaign $mailingCampaign): void
    {
        $mailingCampaignEntity = $this->findOneBy(['uuid' => $mailingCampaign->getUuid()]);

        $this->getEntityManager()->persist($this->mailingCampaignMapper->toEntity(
            mailingCampaign: $mailingCampaign,
            mailingCampaignEntity: $mailingCampaignEntity instanceof MailingCampaignEntity ? $mailingCampaignEntity : null,
        ));
        $this->getEntityManager()->flush();
    }

    public function synchronizeRecommendationImagePath(Uuid $sourceRecommendationUuid, ?string $imagePath): void
    {
        $this->getEntityManager()->getConnection()->createQueryBuilder()
            ->update('mailing_recommendation')
            ->set('image_path', ':imagePath')
            ->where('source_recommendation_uuid = :sourceUuid')
            ->andWhere('campaign_id IN (SELECT id FROM mailing_campaign WHERE status IN (:editableStatuses))')
            ->setParameter('imagePath', $imagePath, null === $imagePath ? ParameterType::NULL : ParameterType::STRING)
            ->setParameter('sourceUuid', $sourceRecommendationUuid->toBinary(), ParameterType::BINARY)
            ->setParameter('editableStatuses', [
                MailingCampaignStatus::DRAFT->value,
                MailingCampaignStatus::READY_FOR_TEST->value,
                MailingCampaignStatus::TEST_SENT->value,
            ], ArrayParameterType::STRING)
            ->executeStatement();
    }

    public function claimCompletionSummaryNotification(Uuid $uuid): bool
    {
        $affectedRows = $this->getEntityManager()->getConnection()->createQueryBuilder()
            ->update('mailing_campaign')
            ->set('summary_notification_claimed_at', ':claimedAt')
            ->where('uuid = :uuid')
            ->andWhere('summary_notification_claimed_at IS NULL')
            ->setParameter('claimedAt', (new DateTimeImmutable())->format('Y-m-d H:i:s'))
            ->setParameter('uuid', $uuid, UuidType::NAME)
            ->executeStatement();

        return 0 < $affectedRows;
    }

    public function delete(MailingCampaign $mailingCampaign): void
    {
        $mailingCampaignEntity = $this->findOneBy(['uuid' => $mailingCampaign->getUuid()]);

        if (!$mailingCampaignEntity instanceof MailingCampaignEntity) {
            return;
        }

        $this->getEntityManager()->remove($mailingCampaignEntity);
        $this->getEntityManager()->flush();
    }
}
