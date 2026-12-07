<?php

declare(strict_types=1);

namespace App\Tests\Functional\Application\Controller;

use App\Application\Mailing\CreateMailingCampaignInput;
use App\Domain\Model\Mailing\MailingCampaignType;
use App\Domain\Repository\MailingCampaignRepositoryInterface;
use App\Infrastructure\Doctrine\Entity\AdminUserEntity;
use App\Kernel;
use App\Tests\Fixtures\CreatesMailingWithNewsletterMask;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\KernelInterface;

final class MailingIndexControllerTest extends WebTestCase
{
    use CreatesMailingWithNewsletterMask;

    /** @param array<string, mixed> $options */
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new Kernel($options['environment'] ?? 'test', $options['debug'] ?? true);
    }

    public function testCampaignSearchAndStatusFilterKeepTheMatchingRow(): void
    {
        $client = static::createClient();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $adminUserEntity = (new AdminUserEntity())
            ->setEmail('mailing-index-' . bin2hex(random_bytes(5)) . '@example.test')
            ->setPassword('unused');
        $entityManager->persist($adminUserEntity);
        $entityManager->flush();
        $client->loginUser($adminUserEntity);

        $uniqueWord = bin2hex(random_bytes(7));
        $mailingCampaign = ($this->configuredCampaignCreator())(
            new CreateMailingCampaignInput(campaignType: MailingCampaignType::NEWSLETTER,
                internalTitle: "Campagne {$uniqueWord}",
                emailSubject: 'Objet de recette',
                publicTitle: 'Titre de recette',
                mainText: 'Contenu de recette',
                subtitle: null,
                callToActionLabel: null,
                callToActionUrl: null,
                bannerImageFile: null,
            ),
        );
        $campaignUrl = '/mailing/' . $mailingCampaign->getUuid()->toRfc4122();
        $outreachCampaign = ($this->configuredCampaignCreator())(new CreateMailingCampaignInput(
            campaignType: MailingCampaignType::OUTREACH,
            internalTitle: "Démarchage {$uniqueWord}",
            emailSubject: 'Objet de démarchage',
            publicTitle: 'Titre de démarchage',
            mainText: 'Contenu de démarchage',
            subtitle: null,
            callToActionLabel: null,
            callToActionUrl: null,
            bannerImageFile: null,
        ));
        $outreachUrl = '/mailing/' . $outreachCampaign->getUuid()->toRfc4122();

        $client->request('GET', "/mailing?query={$uniqueWord}&status=draft");
        self::assertResponseIsSuccessful();
        self::assertStringContainsString($campaignUrl, (string) $client->getResponse()->getContent());

        $client->request('GET', "/mailing?query={$uniqueWord}&status=delivery_sent");
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString($campaignUrl, (string) $client->getResponse()->getContent());

        $client->request('GET', "/mailing?query={$uniqueWord}&type=newsletter");
        self::assertResponseIsSuccessful();
        self::assertStringContainsString($campaignUrl, (string) $client->getResponse()->getContent());
        self::assertStringNotContainsString($outreachUrl, (string) $client->getResponse()->getContent());
        self::assertStringContainsString('mailing-index__type-dot--newsletter', (string) $client->getResponse()->getContent());

        $client->request('GET', "/mailing?query={$uniqueWord}&type=outreach");
        self::assertResponseIsSuccessful();
        self::assertStringContainsString($outreachUrl, (string) $client->getResponse()->getContent());
        self::assertStringNotContainsString($campaignUrl, (string) $client->getResponse()->getContent());
        self::assertStringContainsString('mailing-index__type-dot--outreach', (string) $client->getResponse()->getContent());
    }

    public function testDeliveryProgressAndLastWaveAppearOnIndexAndSendPage(): void
    {
        $client = static::createClient();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $adminUserEntity = (new AdminUserEntity())
            ->setEmail('mailing-progress-' . bin2hex(random_bytes(5)) . '@example.test')
            ->setPassword('unused');
        $entityManager->persist($adminUserEntity);
        $entityManager->flush();
        $client->loginUser($adminUserEntity);

        $campaign = ($this->configuredCampaignCreator())(new CreateMailingCampaignInput(
            campaignType: MailingCampaignType::NEWSLETTER,
            internalTitle: 'Progress ' . bin2hex(random_bytes(5)),
            emailSubject: 'Progress subject',
            publicTitle: 'Progress title',
            mainText: 'Progress message',
            subtitle: null,
            callToActionLabel: null,
            callToActionUrl: null,
            bannerImageFile: null,
        ));
        $campaign->markDeliverySending();
        static::getContainer()->get(MailingCampaignRepositoryInterface::class)->save($campaign);
        $campaignUuid = $campaign->getUuid()->toRfc4122();
        $connection = static::getContainer()->get(Connection::class);
        foreach (['sent', 'pending', 'pending'] as $index => $status) {
            $connection->insert('mailing_delivery_recipient', [
                'campaign_uuid' => $campaignUuid,
                'email_address' => "display{$index}-{$campaignUuid}@example.test",
                'unsubscribe_token' => str_repeat((string) $index, 64),
                'status' => $status,
                'queued_at' => '2026-12-07 10:00:00',
                'updated_at' => '2026-12-07 10:00:00',
            ]);
        }

        $client->request('GET', '/mailing?query=' . urlencode($campaign->getInternalTitle()));
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('role="progressbar"', (string) $client->getResponse()->getContent());
        self::assertStringContainsString('aria-valuenow="1"', (string) $client->getResponse()->getContent());
        self::assertStringContainsString('1/3', (string) $client->getResponse()->getContent());
        self::assertMatchesRegularExpression('/≈ \d{2}\/\d{2} \d{2}:\d{2}/', (string) $client->getResponse()->getContent());

        $client->request('GET', "/mailing/{$campaignUuid}/send");
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('1 / 3 envoyés (33 %)', (string) $client->getResponse()->getContent());
    }
}
