<?php

declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Mailing;

use App\Application\Mailing\Message\SendMailingCampaignRecipientMessage;
use App\Application\Mailing\Message\SendMailingCampaignTestMessage;
use App\Application\Session\Message\GenerateSessionDocumentMessage;
use App\Application\Session\Message\SendSessionNotificationMessage;
use App\Kernel;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Mailer\Event\SentMessageEvent;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mailer\Transport\NullTransport;
use Symfony\Component\Mailer\Transport\Transports;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\EventListener\StopWorkerOnMessageLimitListener;
use Symfony\Component\Messenger\Handler\HandlersLocator;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Middleware\HandleMessageMiddleware;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Messenger\Worker;
use Symfony\Component\Mime\Email;

final class EmailTransportTest extends KernelTestCase
{
    protected static function getKernelClass(): string
    {
        return Kernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel(['environment' => 'test']);
    }

    public function testBusinessEmailsAndPdfHaveSeparateRoutes(): void
    {
        $emailTransport = $this->transport('emails');
        $pdfTransport = $this->transport('async');
        $bus = self::getContainer()->get(MessageBusInterface::class);
        $messages = [
            new SendMailingCampaignRecipientMessage(42, 'campaign', 'never@example.test', 'token'),
            new SendMailingCampaignTestMessage('campaign', 'never@example.test'),
            new SendSessionNotificationMessage(42),
        ];
        foreach ($messages as $message) {
            $bus->dispatch($message);
        }
        $documentMessage = new GenerateSessionDocumentMessage('session');
        $bus->dispatch($documentMessage);
        self::assertSame($messages, array_map(static fn (Envelope $envelope): object => $envelope->getMessage(), $emailTransport->getSent()));
        self::assertSame([$documentMessage], array_map(static fn (Envelope $envelope): object => $envelope->getMessage(), $pdfTransport->getSent()));
        self::assertCount(0, $this->transport('failed')->getSent());
    }

    public function testLegacyEmailReceivedFromAsyncIsHandledWithoutRequeueing(): void
    {
        $envelope = self::getContainer()->get(MessageBusInterface::class)->dispatch(new Envelope(
            new SendMailingCampaignTestMessage('invalid-uuid', 'never@example.test'),
            [new ReceivedStamp('async')],
        ));
        self::assertNotNull($envelope->last(HandledStamp::class));
        self::assertCount(0, $this->transport('emails')->getSent());
        self::assertCount(0, $this->transport('async')->getSent());
    }

    public function testRetriesReturnToTheirOriginalQueueAndExhaustedMessagesKeepTheirOrigin(): void
    {
        foreach (['emails', 'async'] as $receiverName) {
            $transport = $this->transport($receiverName);
            $message = new SendMailingCampaignTestMessage('invalid-uuid', 'never@example.test');
            $event = new WorkerMessageFailedEvent(new Envelope($message), $receiverName, new RuntimeException('simulated SMTP outage'));
            self::getContainer()->get('messenger.retry.send_failed_message_for_retry_listener')->onMessageFailed($event);
            self::assertTrue($event->willRetry());
            self::assertCount(1, $transport->getSent());
            self::assertNotNull($transport->getSent()[0]->last(DelayStamp::class));

            $exhaustedEvent = new WorkerMessageFailedEvent(new Envelope($message, [new RedeliveryStamp(3)]), $receiverName, new RuntimeException('still unavailable'));
            self::getContainer()->get('messenger.retry.send_failed_message_for_retry_listener')->onMessageFailed($exhaustedEvent);
            self::assertFalse($exhaustedEvent->willRetry());
            self::getContainer()->get('messenger.failure.send_failed_message_to_failure_transport_listener')->onMessageFailed($exhaustedEvent);
            $failedEnvelopes = $this->transport('failed')->getSent();
            self::assertSame($receiverName, end($failedEnvelopes)->last(SentToFailureTransportStamp::class)?->getOriginalReceiverName());
        }
    }

    public function testMailerSendsInsideTheBusinessHandlerInsteadOfQueueingAnotherMessage(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::never())->method('dispatch');
        self::getContainer()->set(MessageBusInterface::class, $bus);
        $sentCount = 0;
        $eventDispatcher = new EventDispatcher();
        $eventDispatcher->addListener(SentMessageEvent::class, static function (SentMessageEvent $event) use (&$sentCount): void {
            ++$sentCount;
        });
        self::getContainer()->set('mailer.transports', new Transports(['main' => new NullTransport($eventDispatcher)]));
        self::getContainer()->get(MailerInterface::class)->send((new Email())->from('sender@example.test')->to('recipient@example.test')->subject('No real SMTP')->text('Test'));
        self::assertSame(1, $sentCount);
        self::assertCount(0, $this->transport('emails')->getSent());
        self::assertCount(0, $this->transport('async')->getSent());
    }

    /** @return iterable<string, array{string, bool}> */
    public static function failedRetryModes(): iterable
    {
        yield 'legacy handled synchronously' => ['async', false];
        yield 'email handled synchronously' => ['emails', false];
        yield 'legacy redispatched to current email route' => ['async', true];
        yield 'email redispatched to current email route' => ['emails', true];
    }

    #[DataProvider('failedRetryModes')]
    public function testFailedRetryCommandPreservesOrRedispatchesLegacyMessages(string $origin, bool $redispatch): void
    {
        $failed = $this->transport('failed');
        $envelope = $failed->send(new Envelope(new SendMailingCampaignTestMessage('invalid-uuid', 'never@example.test'), [new SentToFailureTransportStamp($origin)]));
        $id = $envelope->last(TransportMessageIdStamp::class)?->getId();
        self::assertNotNull($id);
        $command = self::getContainer()->get('console.command.messenger_failed_messages_retry');
        $arguments = ['id' => [$id], '--force' => true];
        if ($redispatch) {
            $arguments['--redispatch'] = true;
        }
        self::assertSame(0, (new CommandTester($command))->execute($arguments));
        self::assertSame(0, $failed->getMessageCount());
        self::assertCount(1, $failed->getAcknowledged());
        self::assertCount($redispatch ? 1 : 0, $this->transport('emails')->getSent());
        self::assertCount(0, $this->transport('async')->getSent());
        if ($redispatch) {
            self::assertNull($this->transport('emails')->getSent()[0]->last(SentToFailureTransportStamp::class));
        }
    }

    public function testCooldownUsesTheConfiguredThresholdAndDoesNotBlockPdf(): void
    {
        $previousClock = Clock::get();
        $clock = new MockClock('2026-11-30 10:00:00');
        Clock::set($clock);
        try {
            $locator = self::getContainer()->get('messenger.cooldown_strategy_locator');
            self::assertTrue($locator->has('emails'));
            self::assertFalse($locator->has('async'));
            $strategy = $locator->get('emails');
            $emailEnvelope = new Envelope(new SendSessionNotificationMessage(42));
            for ($failure = 0; 4 > $failure; ++$failure) {
                $strategy->recordFailure('emails', $emailEnvelope, new RuntimeException('SMTP unavailable'));
            }
            self::assertFalse($strategy->checkStatus('emails')->isCoolingDown());
            $strategy->recordFailure('emails', $emailEnvelope, new RuntimeException('SMTP unavailable'));
            self::assertTrue($strategy->checkStatus('emails')->isCoolingDown());
            self::assertSame($clock->now()->modify('+1 second')->format('U.u'), $strategy->checkStatus('emails')->getEnd()?->format('U.u'));

            $this->transport('emails')->send($emailEnvelope);
            $this->transport('async')->send(new Envelope(new GenerateSessionDocumentMessage('pdf')));
            $handled = [];
            $bus = new MessageBus([new HandleMessageMiddleware(new HandlersLocator([
                GenerateSessionDocumentMessage::class => [static function (GenerateSessionDocumentMessage $message) use (&$handled): void { $handled[] = $message->sessionUuid; }],
                SendSessionNotificationMessage::class => [static function (SendSessionNotificationMessage $message): void { self::fail('The cooling email queue must not be consumed.'); }],
            ]))]);
            $eventDispatcher = new EventDispatcher();
            $eventDispatcher->addSubscriber(new StopWorkerOnMessageLimitListener(1));
            $worker = new Worker(['emails' => $this->transport('emails'), 'async' => $this->transport('async')], $bus, $eventDispatcher, clock: $clock, cooldownStrategies: ['emails' => $strategy]);
            $worker->run(['sleep' => 0]);
            self::assertSame(['pdf'], $handled);
            self::assertCount(0, $this->transport('emails')->getAcknowledged());

            $clock->sleep(1);
            self::assertFalse($strategy->checkStatus('emails')->isCoolingDown());
            $strategy->recordFailure('emails', $emailEnvelope, new RuntimeException('SMTP unavailable'));
            self::assertSame($clock->now()->modify('+2 seconds')->format('U.u'), $strategy->checkStatus('emails')->getEnd()?->format('U.u'));
            $clock->sleep(2);
            $strategy->recordSuccess('emails', $emailEnvelope);
            $strategy->recordFailure('emails', $emailEnvelope, new RuntimeException('new failure'));
            self::assertFalse($strategy->checkStatus('emails')->isCoolingDown());
            for ($failure = 0; 20 > $failure; ++$failure) {
                $strategy->recordFailure('emails', $emailEnvelope, new RuntimeException('persistent outage'));
                $status = $strategy->checkStatus('emails');
                if ($status->isCoolingDown()) {
                    self::assertLessThanOrEqual(60, $status->getEnd()->getTimestamp() - $clock->now()->getTimestamp());
                    $clock->sleep(60);
                }
            }
        } finally {
            Clock::set($previousClock);
        }
    }

    private function transport(string $name): InMemoryTransport
    {
        $transport = self::getContainer()->get('messenger.transport.' . $name);
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        return $transport;
    }
}
