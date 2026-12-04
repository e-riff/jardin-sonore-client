<?php

declare(strict_types=1);

namespace App\Tests\Functional\Application\Controller;

use App\Application\Mailing\CreateMailingAudienceMask;
use App\Application\Mailing\CreateMailingAudienceMaskInput;
use App\Application\Mailing\GetMailingAudienceMask;
use App\Application\Mailing\NewsletterAudienceResolution;
use App\Application\Mailing\NewsletterAudienceResolverInterface;
use App\Domain\Model\AddressBook\OrganizationType;
use App\Domain\Model\Mailing\MailingAudienceMask;
use App\Domain\Model\Mailing\MailingCampaign;
use App\Domain\Model\Mailing\MailingCampaignType;
use App\Domain\Model\Mailing\NewsletterAudienceFilter;
use App\Domain\Repository\MailingAudienceMaskRepositoryInterface;
use App\Domain\Repository\MailingCampaignRepositoryInterface;
use App\Infrastructure\Doctrine\Entity\AdminUserEntity;
use App\Kernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Uid\Uuid;

final class MailingAudienceMaskControllerTest extends WebTestCase
{
    /** @return iterable<string, array{bool, MailingCampaignType}> */
    public static function previewTypes(): iterable
    {
        yield 'reserved newsletter' => [true, MailingCampaignType::NEWSLETTER];
        yield 'ordinary outreach' => [false, MailingCampaignType::OUTREACH];
    }

    #[DataProvider('previewTypes')]
    public function testMaskPreviewUsesItsCampaignEligibility(bool $reserved, MailingCampaignType $expectedType): void
    {
        $client = self::createClient(['environment' => 'test']);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->getConnection()->beginTransaction();
        try {
            $adminUserEntity = (new AdminUserEntity())->setEmail('preview-type-' . bin2hex(random_bytes(6)) . '@example.test')->setPassword('unused');
            $entityManager->persist($adminUserEntity);
            $entityManager->flush();
            $client->loginUser($adminUserEntity);
            $mailingAudienceMask = new MailingAudienceMask('Eligibility preview', new NewsletterAudienceFilter(departmentCodes: ['42']));
            if ($reserved) {
                $mailingAudienceMask->reserveForNewsletter();
            }
            self::getContainer()->get(MailingAudienceMaskRepositoryInterface::class)->save($mailingAudienceMask);
            $resolver = $this->createMock(NewsletterAudienceResolverInterface::class);
            $resolver->expects(self::once())->method('resolve')->with(
                self::callback(static fn (NewsletterAudienceFilter $filter): bool => $filter->includesFreeSubscribers() === $reserved),
                10,
                $expectedType,
            )->willReturn(new NewsletterAudienceResolution(0, []));
            self::getContainer()->set(NewsletterAudienceResolverInterface::class, $resolver);
            $client->request('GET', '/mailing/audience-masks/' . $mailingAudienceMask->getUuid()->toRfc4122() . '/edit');
            self::assertResponseIsSuccessful();
        } finally {
            $entityManager->getConnection()->rollBack();
        }
    }

    public function testApplyingAMaskRequiresReviewBeforeChangingTheCampaign(): void
    {
        $client = self::createClient(['environment' => 'test']);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $admin = (new AdminUserEntity())->setEmail('mask-preview-' . bin2hex(random_bytes(5)) . '@example.test')->setPassword('unused');
        $entityManager->persist($admin);
        $entityManager->flush();
        $client->loginUser($admin);
        $mask = (self::getContainer()->get(CreateMailingAudienceMask::class))(new CreateMailingAudienceMaskInput('Preview mask', new NewsletterAudienceFilter(departmentCodes: ['69'])));
        $campaign = new MailingCampaign('Preview', 'Subject', 'Title', 'Text', 'default', new NewsletterAudienceFilter(departmentCodes: ['42']));
        $repository = self::getContainer()->get(MailingCampaignRepositoryInterface::class);
        $repository->save($campaign);
        $crawler = $client->request('GET', '/mailing/audience-masks?campaign=' . $campaign->getUuid()->toRfc4122());
        $action = '/mailing/audience-masks/' . $mask->getUuid()->toRfc4122() . '/apply-to-campaign/' . $campaign->getUuid()->toRfc4122();
        $form = $crawler->filterXPath('//form[@action="' . $action . '"]')->form();
        $crawler = $client->submit($form);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Vérifier le changement d’audience', (string) $client->getResponse()->getContent());
        $repository = self::getContainer()->get(MailingCampaignRepositoryInterface::class);
        self::assertSame(['42'], $repository->findByUuid($campaign->getUuid())->getAudienceFilter()->getDepartmentCodes());
        $client->submit($crawler->filterXPath('//form[input[@name="revision"]]')->form());
        self::assertResponseRedirects();
        $repository = self::getContainer()->get(MailingCampaignRepositoryInterface::class);
        self::assertSame(['69'], $repository->findByUuid($campaign->getUuid())->getAudienceFilter()->getDepartmentCodes());
    }

    /** @param array<string, mixed> $options */
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new Kernel($options['environment'] ?? 'test', $options['debug'] ?? true);
    }

    public function testCatalogAndEditorShowFullMaskActionsAndCriteria(): void
    {
        $client = static::createClient();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $adminUserEntity = (new AdminUserEntity())->setEmail('audience-mask-' . bin2hex(random_bytes(5)) . '@example.test')->setPassword('unused');
        $entityManager->persist($adminUserEntity);
        $entityManager->flush();
        $client->loginUser($adminUserEntity);
        $mailingAudienceMask = (static::getContainer()->get(CreateMailingAudienceMask::class))(
            new CreateMailingAudienceMaskInput('Masque de recette', new NewsletterAudienceFilter(includeFreeSubscribers: true)),
        );

        $client->request('GET', '/mailing/audience-masks');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('/mailing/audience-masks/new', (string) $client->getResponse()->getContent());
        self::assertStringContainsString('/mailing/audience-masks/' . $mailingAudienceMask->getUuid()->toRfc4122() . '/edit', (string) $client->getResponse()->getContent());

        $client->request('GET', '/mailing/audience-masks?query=aucun-resultat-possible');
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('/mailing/audience-masks/' . $mailingAudienceMask->getUuid()->toRfc4122() . '/edit', (string) $client->getResponse()->getContent());

        $client->request('GET', '/mailing/audience-masks?query=recette');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('/mailing/audience-masks/' . $mailingAudienceMask->getUuid()->toRfc4122() . '/edit', (string) $client->getResponse()->getContent());

        $client->request('GET', '/mailing/audience-masks/new');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Types d’établissement', (string) $client->getResponse()->getContent());
        self::assertStringContainsString('Vider les communes', (string) $client->getResponse()->getContent());

        $client->request('GET', '/mailing/audience-masks/' . $mailingAudienceMask->getUuid()->toRfc4122() . '/edit');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Masque de recette', (string) $client->getResponse()->getContent());
    }

    public function testDuplicationCopiesCriteriaWithoutNewsletterReservation(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->getConnection()->beginTransaction();
        try {
            $adminUserEntity = (new AdminUserEntity())->setEmail('mask-copy-' . bin2hex(random_bytes(5)) . '@example.test')->setPassword('unused');
            $entityManager->persist($adminUserEntity);
            $entityManager->flush();
            $client->loginUser($adminUserEntity);
            $mailingAudienceMask = new MailingAudienceMask('Original duplication ' . bin2hex(random_bytes(5)), new NewsletterAudienceFilter(departmentCodes: ['42']), ['42218']);
            $mailingAudienceMask->reserveForNewsletter();
            static::getContainer()->get(MailingAudienceMaskRepositoryInterface::class)->save($mailingAudienceMask);
            $duplicateUrl = '/mailing/audience-masks/' . $mailingAudienceMask->getUuid()->toRfc4122() . '/duplicate';

            $client->request('POST', $duplicateUrl, ['_token' => 'invalid']);
            self::assertResponseStatusCodeSame(403);
            $crawler = $client->request('GET', '/mailing/audience-masks?query=' . urlencode($mailingAudienceMask->getName()));
            self::assertResponseIsSuccessful();
            self::assertCount(2, $crawler->filterXPath('//details[@class="audience-mask-disclosure"]'));
            self::assertCount(0, $crawler->filterXPath('//details[@class="audience-mask-disclosure"][@open]'));
            $client->submit($crawler->filterXPath('//form[@action="' . $duplicateUrl . '"]')->form());
            self::assertResponseStatusCodeSame(303);
            $location = $client->getResponse()->headers->get('Location');
            self::assertNotNull($location);
            self::assertMatchesRegularExpression('~/mailing/audience-masks/([^/]+)/edit$~', $location);
            preg_match('~/mailing/audience-masks/([^/]+)/edit$~', $location, $matches);
            $duplicatedMailingAudienceMask = (static::getContainer()->get(GetMailingAudienceMask::class))(Uuid::fromString($matches[1]));
            self::assertNotNull($duplicatedMailingAudienceMask);
            self::assertNotEquals($mailingAudienceMask->getUuid(), $duplicatedMailingAudienceMask->getUuid());
            self::assertSame($mailingAudienceMask->getName() . ' (copie)', $duplicatedMailingAudienceMask->getName());
            self::assertEquals($mailingAudienceMask->getAudienceFilter(), $duplicatedMailingAudienceMask->getAudienceFilter());
            self::assertSame(['42218'], $duplicatedMailingAudienceMask->getMaterializedMunicipalityInseeCodes());
            self::assertFalse($duplicatedMailingAudienceMask->isNewsletterMask());
            self::assertTrue((static::getContainer()->get(GetMailingAudienceMask::class))($mailingAudienceMask->getUuid())->isNewsletterMask());
        } finally {
            $entityManager->getConnection()->rollBack();
        }
    }

    public function testDeletionRequiresCsrfAndRemovesMaskFromCatalog(): void
    {
        $client = static::createClient();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $adminUserEntity = (new AdminUserEntity())->setEmail('audience-delete-' . bin2hex(random_bytes(5)) . '@example.test')->setPassword('unused');
        $entityManager->persist($adminUserEntity);
        $entityManager->flush();
        $client->loginUser($adminUserEntity);
        $mailingAudienceMask = (static::getContainer()->get(CreateMailingAudienceMask::class))(
            new CreateMailingAudienceMaskInput('Masque à supprimer', new NewsletterAudienceFilter(includeFreeSubscribers: true)),
        );
        $maskUuid = $mailingAudienceMask->getUuid()->toRfc4122();
        $deleteUrl = '/mailing/audience-masks/' . $maskUuid . '/delete';

        $client->request('POST', $deleteUrl, ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);
        self::assertNotNull((static::getContainer()->get(GetMailingAudienceMask::class))($mailingAudienceMask->getUuid()));

        $crawler = $client->request('GET', '/mailing/audience-masks/' . $maskUuid . '/edit');
        self::assertResponseIsSuccessful();
        $csrfToken = $crawler->filterXPath('//*[@data-confirmation-dialog-token-value]')->first()->attr('data-confirmation-dialog-token-value');
        self::assertNotNull($csrfToken);
        $client->request('POST', $deleteUrl, ['_token' => $csrfToken]);
        self::assertResponseRedirects('/mailing/audience-masks');
        self::assertNull((static::getContainer()->get(GetMailingAudienceMask::class))($mailingAudienceMask->getUuid()));
    }

    public function testCatalogDisplaysTranslatedOrganizationTypes(): void
    {
        $client = static::createClient();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $adminUserEntity = (new AdminUserEntity())->setEmail('audience-types-' . bin2hex(random_bytes(5)) . '@example.test')->setPassword('unused');
        $entityManager->persist($adminUserEntity);
        $entityManager->flush();
        $client->loginUser($adminUserEntity);
        (static::getContainer()->get(CreateMailingAudienceMask::class))(
            new CreateMailingAudienceMaskInput('Masque MJC', new NewsletterAudienceFilter(organizationTypes: [OrganizationType::MJC])),
        );

        $client->request('GET', '/mailing/audience-masks?query=Masque%20MJC');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Types : MJC - maison pour tous', (string) $client->getResponse()->getContent());
    }
}
