<?php

declare(strict_types=1);

namespace App\Application\Command;

use App\Application\Mailing\MailingCampaignDeliveryTransactionInterface;
use App\Application\Mailing\MailingDeliveryQueueInterface;
use App\Application\Mailing\MailingExecutionLockInterface;
use App\Application\Mailing\Message\SendMailingCampaignRecipientMessage;
use App\Domain\Model\Mailing\MailingCampaign;
use App\Domain\Model\Mailing\MailingCampaignStatus;
use App\Domain\Repository\MailingCampaignRepositoryInterface;
use DateInterval;
use DateTimeImmutable;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\BatchDispatcher;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;

#[AsCommand(
    name: 'app:mailing:dispatch-pending-campaigns',
    description: 'Dispatch the next newsletter delivery waves to Messenger respecting the configured time window limit.',
)]
#[WithMonologChannel('mailing_delivery')]
final readonly class DispatchPendingMailingCampaignsCommand
{
    public function __construct(
        private MailingDeliveryQueueInterface $mailingDeliveryQueue,
        private MailingCampaignRepositoryInterface $mailingCampaignRepository,
        private MessageBusInterface $messageBus,
        #[Autowire('%app.mailing.window_limit%')]
        private int $mailingWindowLimit,
        #[Autowire('%app.mailing.window_minutes%')]
        private int $mailingWindowMinutes,
        #[Autowire('%app.mailing.dispatch_batch_size%')]
        private int $mailingDispatchBatchSize,
        private LoggerInterface $mailingDeliveryLogger,
        private MailingExecutionLockInterface $mailingExecutionLock,
        private MailingCampaignDeliveryTransactionInterface $mailingCampaignDeliveryTransaction,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        return $this->mailingExecutionLock->run('dispatch', fn (): int => $this->dispatch($io));
    }

    private function dispatch(SymfonyStyle $io): int
    {
        $windowLimit = max(1, $this->mailingWindowLimit);
        $windowMinutes = max(1, $this->mailingWindowMinutes);
        $dispatchBatchSize = max(1, $this->mailingDispatchBatchSize);
        $alreadyDispatched = $this->mailingDeliveryQueue->countRecentlyDispatched(
            (new DateTimeImmutable())->sub(new DateInterval("PT{$windowMinutes}M")),
        );
        $remainingCapacity = max(0, $windowLimit - $alreadyDispatched);

        if (0 === $remainingCapacity) {
            $this->mailingDeliveryLogger->info('Newsletter dispatch skipped because window capacity is exhausted.', [
                'window_limit' => $windowLimit,
                'window_minutes' => $windowMinutes,
                'already_dispatched_in_window' => $alreadyDispatched,
            ]);
            $io->note("Mailing capacity already reached for the last {$windowMinutes} minute(s).");

            return Command::SUCCESS;
        }

        $dispatchedCount = 0;

        foreach ($this->mailingDeliveryQueue->findCampaignUuidsWithPendingRecipients() as $campaignUuid) {
            if (0 >= $remainingCapacity || !Uuid::isValid($campaignUuid)) {
                break;
            }

            $mailingCampaign = $this->mailingCampaignRepository->findFreshByUuid(Uuid::fromString($campaignUuid));

            if (null === $mailingCampaign) {
                continue;
            }

            if (!in_array($mailingCampaign->getStatus(), [
                MailingCampaignStatus::DELIVERY_QUEUED,
                MailingCampaignStatus::DELIVERY_SENDING,
                MailingCampaignStatus::DELIVERY_FAILED,
            ], true)) {
                continue;
            }

            $claimedRecipients = $this->dispatchWave($mailingCampaign, min($dispatchBatchSize, $remainingCapacity));
            if ([] === $claimedRecipients) {
                continue;
            }

            $this->mailingDeliveryLogger->info('Newsletter delivery wave dispatched to Messenger.', [
                'campaign_uuid' => $mailingCampaign->getUuid()->toRfc4122(),
                'campaign_title' => $mailingCampaign->getInternalTitle(),
                'wave_size' => count($claimedRecipients),
                'remaining_window_capacity_before_wave' => $remainingCapacity,
                'window_limit' => $windowLimit,
                'window_minutes' => $windowMinutes,
                'recipient_emails' => array_map(
                    static fn (array $claimedRecipient): string => $claimedRecipient['email_address'],
                    $claimedRecipients,
                ),
            ]);

            $dispatchedCount += count($claimedRecipients);
            $remainingCapacity -= count($claimedRecipients);
        }

        $this->mailingDeliveryLogger->info('Newsletter dispatch command completed.', [
            'dispatched_count' => $dispatchedCount,
            'window_limit' => $windowLimit,
            'window_minutes' => $windowMinutes,
            'already_dispatched_in_window' => $alreadyDispatched,
        ]);
        $io->success("{$dispatchedCount} newsletter recipient(s) dispatched to Messenger.");

        return Command::SUCCESS;
    }

    /** @return list<array{id:int, campaign_uuid:string, email_address:string, unsubscribe_token:string, display_name:?string}> */
    private function dispatchWave(MailingCampaign $mailingCampaign, int $limit): array
    {
        return $this->mailingCampaignDeliveryTransaction->run(function () use ($mailingCampaign, $limit): array {
            $mailingCampaign = $this->mailingCampaignRepository->findForDeliveryDispatch($mailingCampaign->getUuid());
            if (null === $mailingCampaign || !in_array($mailingCampaign->getStatus(), [
                MailingCampaignStatus::DELIVERY_QUEUED,
                MailingCampaignStatus::DELIVERY_SENDING,
                MailingCampaignStatus::DELIVERY_FAILED,
            ], true)) {
                return [];
            }

            if (MailingCampaignStatus::DELIVERY_SENDING !== $mailingCampaign->getStatus()
                && !$this->mailingCampaignRepository->transitionDeliveryStatus($mailingCampaign->getUuid(), [MailingCampaignStatus::DELIVERY_QUEUED, MailingCampaignStatus::DELIVERY_FAILED], MailingCampaignStatus::DELIVERY_SENDING)) {
                return [];
            }

            $claimedRecipients = $this->mailingDeliveryQueue->claimPendingRecipients($mailingCampaign->getUuid()->toRfc4122(), $limit);
            if ([] === $claimedRecipients) {
                return [];
            }

            $messages = array_map(static fn (array $claimedRecipient): SendMailingCampaignRecipientMessage => new SendMailingCampaignRecipientMessage(
                deliveryRecipientId: (int) $claimedRecipient['id'],
                campaignUuid: $claimedRecipient['campaign_uuid'],
                recipientEmail: $claimedRecipient['email_address'],
                unsubscribeToken: $claimedRecipient['unsubscribe_token'],
                displayName: $claimedRecipient['display_name'],
            ), $claimedRecipients);
            (new BatchDispatcher($this->messageBus))->dispatch($messages);

            return $claimedRecipients;
        });
    }
}
