<?php

declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Mailing;

use App\Domain\Model\Mailing\MailingCampaign;
use App\Domain\Model\Mailing\MailingCampaignStatus;
use App\Domain\Model\Mailing\NewsletterAudienceFilter;
use App\Domain\Repository\MailingCampaignRepositoryInterface;
use App\Infrastructure\Mailing\DoctrineMailingExecutionLock;
use App\Kernel;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Doctrine\DBAL\ParameterType;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;

final class MailingExecutionLockTest extends KernelTestCase
{
    protected static function getKernelClass(): string
    {
        return Kernel::class;
    }

    public function testSeparateConnectionsCannotEnterSameLockAndExceptionReleasesIt(): void
    {
        self::bootKernel(['environment' => 'test']);
        $connection = self::getContainer()->get(Connection::class);
        $otherConnection = DriverManager::getConnection($connection->getParams());
        $first = new DoctrineMailingExecutionLock($connection);
        $second = new DoctrineMailingExecutionLock($otherConnection);
        $key = 'test-' . bin2hex(random_bytes(6));
        try {
            $first->run($key, function () use ($second, $key): void {
                try {
                    $second->run($key, static function (): void { self::fail('Concurrent entry'); });
                    self::fail('Expected lock contention');
                } catch (RecoverableMessageHandlingException) {
                    self::assertTrue(true);
                }
                throw new RuntimeException('release');
            });
        } catch (RuntimeException $exception) {
            self::assertSame('release', $exception->getMessage());
        }
        self::assertSame('released', $second->run($key, static fn (): string => 'released'));
        $otherConnection->close();
    }

    public function testDeliveryWaveLocksTheCampaignAgainstAConcurrentStop(): void
    {
        self::bootKernel(['environment' => 'test']);
        $connection = self::getContainer()->get(Connection::class);
        self::assertStringEndsWith('_test', (string) $connection->getDatabase());
        $repository = self::getContainer()->get(MailingCampaignRepositoryInterface::class);
        $campaign = new MailingCampaign('Delivery lock test', 'Subject', 'Title', 'Body', 'default', NewsletterAudienceFilter::empty(), status: MailingCampaignStatus::DELIVERY_SENDING);
        $repository->save($campaign);
        $otherConnection = DriverManager::getConnection($connection->getParams());
        $otherConnection->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');
        try {
            $connection->beginTransaction();
            self::assertSame(MailingCampaignStatus::DELIVERY_SENDING, $repository->findForDeliveryDispatch($campaign->getUuid())?->getStatus());
            try {
                $otherConnection->executeStatement('UPDATE mailing_campaign SET status = ? WHERE uuid = ?', [MailingCampaignStatus::DELIVERY_STOPPED->value, $campaign->getUuid()->toBinary()], [ParameterType::STRING, ParameterType::BINARY]);
                self::fail('A concurrent stop must wait for the delivery transaction.');
            } catch (LockWaitTimeoutException) {
                self::assertTrue(true);
            }
            $connection->commit();
            self::assertSame(1, $otherConnection->executeStatement('UPDATE mailing_campaign SET status = ? WHERE uuid = ?', [MailingCampaignStatus::DELIVERY_STOPPED->value, $campaign->getUuid()->toBinary()], [ParameterType::STRING, ParameterType::BINARY]));
            self::assertSame(MailingCampaignStatus::DELIVERY_STOPPED, $repository->findFreshByUuid($campaign->getUuid())?->getStatus());
        } finally {
            while ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            $otherConnection->close();
            $repository->delete($campaign);
        }
    }
}
