<?php

declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Mailing;

use App\Application\Command\DispatchPendingMailingCampaignsCommand;
use App\Application\Mailing\MailingCampaignDeliveryTransactionInterface;
use App\Application\Mailing\MailingDeliveryQueueInterface;
use App\Application\Mailing\MailingExecutionLockInterface;
use App\Application\Mailing\Message\SendMailingCampaignRecipientMessage;
use App\Application\Session\Message\SendSessionNotificationMessage;
use App\Domain\Model\Mailing\MailingCampaign;
use App\Domain\Model\Mailing\MailingCampaignStatus;
use App\Domain\Model\Mailing\NewsletterAudienceFilter;
use App\Domain\Model\Mailing\NewsletterRecipient;
use App\Domain\Model\ValueObject\EmailAddress;
use App\Domain\Repository\MailingCampaignRepositoryInterface;
use App\Kernel;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use RuntimeException;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\Connection as MessengerConnection;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\DoctrineTransport;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\BatchSendFailedException;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\SendMessageMiddleware;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Messenger\Transport\Sender\BatchSenderInterface;
use Symfony\Component\Messenger\Transport\Sender\SendersLocator;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;

final class MailingBatchDispatchTest extends KernelTestCase
{
    private Connection $connection;
    private MailingDeliveryQueueInterface $queue;
    private MailingCampaignRepositoryInterface $campaignRepository;
    private DoctrineTransport $transport;

    protected static function getKernelClass(): string
    {
        return Kernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel(['environment' => 'test']);
        $this->connection = self::getContainer()->get(Connection::class);
        self::assertStringEndsWith('_test', (string) $this->connection->getDatabase());
        $this->connection->executeStatement('CREATE TEMPORARY TABLE IF NOT EXISTS messenger_batch_test (id BIGINT AUTO_INCREMENT PRIMARY KEY, body LONGTEXT NOT NULL, headers LONGTEXT NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL, available_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL)');
        $this->connection->beginTransaction();
        $this->connection->executeStatement("UPDATE mailing_delivery_recipient SET status = 'cancelled', dispatched_at = NULL");
        $this->queue = self::getContainer()->get(MailingDeliveryQueueInterface::class);
        $this->campaignRepository = self::getContainer()->get(MailingCampaignRepositoryInterface::class);
        $this->transport = new DoctrineTransport(new MessengerConnection(['table_name' => 'messenger_batch_test', 'queue_name' => 'emails', 'auto_setup' => false], $this->connection), new PhpSerializer());
        $lock = $this->createStub(MailingExecutionLockInterface::class);
        $lock->method('run')->willReturnCallback(static fn (string $key, callable $operation): mixed => $operation());
        self::getContainer()->set(MailingExecutionLockInterface::class, $lock);
    }

    protected function tearDown(): void
    {
        while ($this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
        parent::tearDown();
    }

    public function testWaveUsesOneInsertAndPreservesEveryRecipientIdentity(): void
    {
        $campaign = $this->campaign(3);
        $command = $this->command($this->transport);
        $debugDataHolder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(DebugDataHolder::class, $debugDataHolder);
        $debugDataHolder->reset();
        self::assertSame(Command::SUCCESS, $command($this->io()));
        $insertCount = 0;
        foreach ($debugDataHolder->getData() as $queries) {
            foreach ($queries as $query) {
                if (str_starts_with(strtoupper(ltrim($query['sql'])), 'INSERT INTO MESSENGER_BATCH_TEST')) {
                    ++$insertCount;
                }
            }
        }
        self::assertSame(1, $insertCount, 'A multi-recipient wave should use a single Doctrine batch INSERT.');
        $serializer = new PhpSerializer();
        $messages = [];
        foreach ($this->connection->fetchAllAssociative('SELECT body, headers FROM messenger_batch_test ORDER BY id') as $row) {
            $message = $serializer->decode(['body' => $row['body'], 'headers' => json_decode($row['headers'], true, flags: JSON_THROW_ON_ERROR)])->getMessage();
            self::assertInstanceOf(SendMailingCampaignRecipientMessage::class, $message);
            $recipient = $this->queue->findDeliveryRecipient($message->deliveryRecipientId);
            self::assertNotNull($recipient);
            self::assertSame($campaign->getUuid()->toRfc4122(), $message->campaignUuid);
            self::assertSame($recipient->recipient->getEmailAddress()->value(), $message->recipientEmail);
            self::assertSame($recipient->recipient->getUnsubscribeToken(), $message->unsubscribeToken);
            self::assertSame($recipient->recipient->getDisplayName(), $message->displayName);
            self::assertSame('processing', $recipient->status);
            $messages[] = $message->deliveryRecipientId;
        }
        self::assertCount(3, array_unique($messages));
        self::assertSame(Command::SUCCESS, $command($this->io()));
        self::assertSame(3, $this->messageCount());
    }

    public function testWindowAndBatchLimitsAreRespectedAndNotificationsRemainOutsideQuota(): void
    {
        $campaign = $this->campaign(6);
        $notifications = self::getContainer()->get('messenger.transport.emails');
        self::assertInstanceOf(InMemoryTransport::class, $notifications);
        $notificationBus = new MessageBus([new SendMessageMiddleware(self::getContainer()->get('messenger.senders_locator'))]);
        $notificationBus->dispatch(new SendSessionNotificationMessage(42));
        self::assertSame(0, $this->queue->countRecentlyDispatched(new DateTimeImmutable('-60 minutes')));
        // Use another command instance with the real Doctrine sender, without initializing the application's command service yet.
        $command = $this->command($this->transport);
        $command($this->io());
        self::assertSame(3, $this->messageCount());
        $command($this->io());
        self::assertSame(4, $this->messageCount());
        $command($this->io());
        self::assertSame(4, $this->messageCount());
        self::assertSame(2, $this->queue->getCampaignDeliveryCounts($campaign->getUuid()->toRfc4122())['pending']);
        $notificationBus->dispatch(new SendSessionNotificationMessage(43));
        self::assertCount(2, $notifications->getSent());
        self::assertSame(4, $this->queue->countRecentlyDispatched(new DateTimeImmutable('-60 minutes')));
    }

    /** @return iterable<string, array{string}> */
    public static function transportFailures(): iterable
    {
        yield 'before writing' => ['before'];
        yield 'after writing' => ['after'];
        yield 'partially written batch' => ['partial'];
    }

    #[DataProvider('transportFailures')]
    public function testFailedWaveRollsBackClaimsCampaignStateAndMessages(string $failureMode): void
    {
        $campaign = $this->campaign(3);
        $command = $this->command(new FaultInjectingEmailSender($this->transport, $failureMode));
        try {
            $command($this->io());
            self::fail('The injected transport failure must reach the caller.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('injected', $exception->getMessage());
        }
        self::assertSame(0, $this->messageCount());
        self::assertSame(3, $this->queue->getCampaignDeliveryCounts($campaign->getUuid()->toRfc4122())['pending']);
        self::assertSame(0, $this->queue->countRecentlyDispatched(new DateTimeImmutable('-60 minutes')));
        self::assertSame(MailingCampaignStatus::DELIVERY_QUEUED, $this->campaignRepository->findFreshByUuid($campaign->getUuid())?->getStatus());
        self::assertSame(Command::SUCCESS, $this->command($this->transport)($this->io()));
        self::assertSame(3, $this->messageCount());
        self::assertSame(3, $this->queue->getCampaignDeliveryCounts($campaign->getUuid()->toRfc4122())['processing']);
    }

    public function testPreparingTheSecondMessageCannotLeaveTheFirstOneQueued(): void
    {
        $campaign = $this->campaign(3);
        $middleware = new class implements MiddlewareInterface {
            private int $seen = 0;

            public function handle(Envelope $envelope, StackInterface $stack): Envelope
            {
                if (2 === ++$this->seen) {
                    throw new RuntimeException('injected preparation failure');
                }

                return $stack->next()->handle($envelope, $stack);
            }
        };
        $command = $this->command($this->transport, [$middleware]);
        try {
            $command($this->io());
            self::fail('Expected preparation failure.');
        } catch (RuntimeException $exception) {
            self::assertSame('injected preparation failure', $exception->getMessage());
        }
        self::assertSame(0, $this->messageCount());
        self::assertSame(3, $this->queue->getCampaignDeliveryCounts($campaign->getUuid()->toRfc4122())['pending']);
    }

    public function testAFailedLaterWaveDoesNotUndoAnEarlierCommittedWave(): void
    {
        $firstCampaign = $this->campaign(2);
        $secondCampaign = $this->campaign(2);
        $command = $this->command(new FaultInjectingEmailSender($this->transport, 'after', 2));
        try {
            $command($this->io());
            self::fail('Expected second-wave failure.');
        } catch (RuntimeException) {
        }
        self::assertSame(2, $this->messageCount());
        self::assertSame(2, $this->queue->getCampaignDeliveryCounts($firstCampaign->getUuid()->toRfc4122())['processing']);
        self::assertSame(2, $this->queue->getCampaignDeliveryCounts($secondCampaign->getUuid()->toRfc4122())['pending']);
    }

    public function testStoppedCampaignIsNotClaimedOrSent(): void
    {
        $campaign = $this->campaign(2, MailingCampaignStatus::DELIVERY_STOPPED);
        $this->command($this->transport)($this->io());
        self::assertSame(0, $this->messageCount());
        self::assertSame(2, $this->queue->getCampaignDeliveryCounts($campaign->getUuid()->toRfc4122())['pending']);
    }

    public function testStopAfterReadingASendingCampaignPreventsTheNextWave(): void
    {
        $campaign = $this->campaign(2, MailingCampaignStatus::DELIVERY_SENDING);
        $transaction = new class(self::getContainer()->get(MailingCampaignDeliveryTransactionInterface::class), $this->campaignRepository, $campaign) implements MailingCampaignDeliveryTransactionInterface {
            public function __construct(private MailingCampaignDeliveryTransactionInterface $transaction, private MailingCampaignRepositoryInterface $repository, private MailingCampaign $campaign)
            {
            }

            public function run(callable $operation): mixed
            {
                $this->repository->transitionDeliveryStatus($this->campaign->getUuid(), [MailingCampaignStatus::DELIVERY_SENDING], MailingCampaignStatus::DELIVERY_STOPPED);

                return $this->transaction->run($operation);
            }
        };
        $this->command($this->transport, transaction: $transaction)($this->io());
        self::assertSame(0, $this->messageCount());
        self::assertSame(2, $this->queue->getCampaignDeliveryCounts($campaign->getUuid()->toRfc4122())['pending']);
        self::assertSame(0, $this->queue->countRecentlyDispatched(new DateTimeImmutable('-60 minutes')));
    }

    private function campaign(int $recipientCount, MailingCampaignStatus $status = MailingCampaignStatus::DELIVERY_QUEUED): MailingCampaign
    {
        $campaign = new MailingCampaign('Batch test', 'Subject', 'Title', 'Text', 'default', NewsletterAudienceFilter::empty(), status: $status);
        $this->campaignRepository->save($campaign);
        $recipients = [];
        for ($index = 0; $index < $recipientCount; ++$index) {
            $recipients[] = new NewsletterRecipient(new EmailAddress('batch-' . bin2hex(random_bytes(6)) . '@example.test'), 'token-' . $index, 'Recipient ' . $index);
        }
        $this->queue->seedCampaignRecipients($campaign->getUuid()->toRfc4122(), $recipients);

        return $campaign;
    }

    /** @param list<MiddlewareInterface> $middleware */
    private function command(BatchSenderInterface $sender, array $middleware = [], ?MailingCampaignDeliveryTransactionInterface $transaction = null): DispatchPendingMailingCampaignsCommand
    {
        $bus = new MessageBus([...$middleware, new SendMessageMiddleware(new SendersLocator([SendMailingCampaignRecipientMessage::class => ['emails']], new ServiceLocator(['emails' => static fn (): BatchSenderInterface => $sender])))]);

        return new DispatchPendingMailingCampaignsCommand(
            $this->queue,
            $this->campaignRepository,
            $bus,
            4,
            60,
            3,
            new NullLogger(),
            self::getContainer()->get(MailingExecutionLockInterface::class),
            $transaction ?? self::getContainer()->get(MailingCampaignDeliveryTransactionInterface::class),
        );
    }

    private function messageCount(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM messenger_batch_test');
    }

    private function io(): SymfonyStyle
    {
        return new SymfonyStyle(new ArrayInput([]), new BufferedOutput());
    }
}

final class FaultInjectingEmailSender implements BatchSenderInterface
{
    private int $calls = 0;

    public function __construct(private DoctrineTransport $transport, private string $mode, private int $failOnCall = 1)
    {
    }

    public function send(Envelope $envelope): Envelope
    {
        if (++$this->calls !== $this->failOnCall) {
            return $this->transport->send($envelope);
        }
        if ('before' !== $this->mode) {
            $this->transport->send($envelope);
        }
        throw new RuntimeException('injected transport failure');
    }

    public function sendBatch(array $envelopes): array
    {
        if (++$this->calls !== $this->failOnCall) {
            return $this->transport->sendBatch($envelopes);
        }
        if ('partial' === $this->mode) {
            $key = array_key_first($envelopes);
            $sent = [$key => $this->transport->send($envelopes[$key])];
            $failures = array_fill_keys(array_keys(array_diff_key($envelopes, $sent)), new RuntimeException('injected partial failure'));
            throw new BatchSendFailedException($sent, $failures);
        }
        if ('after' === $this->mode) {
            $this->transport->sendBatch($envelopes);
        }
        throw new RuntimeException('injected batch failure');
    }
}
