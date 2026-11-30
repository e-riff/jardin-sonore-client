<?php

declare(strict_types=1);

namespace App\Tests\Functional\Application\Controller;

use App\Infrastructure\Doctrine\Entity\AdminUserEntity;
use App\Infrastructure\Doctrine\Entity\CommercialActionEntity;
use App\Infrastructure\Doctrine\Entity\CommercialProjectEntity;
use App\Infrastructure\Doctrine\Entity\OrganizationEntity;
use App\Kernel;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpKernel\KernelInterface;

final class CommercialActionControllerTest extends WebTestCase
{
    /** @param array<string, mixed> $options */
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new Kernel($options['environment'] ?? 'test', $options['debug'] ?? true);
    }

    public function testActionPostponeAndCompletionKeepHistory(): void
    {
        $client = static::createClient();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(5));
        $adminUserEntity = (new AdminUserEntity())->setEmail("action-{$suffix}@example.test")->setPassword('unused');
        $organizationEntity = (new OrganizationEntity())->setName("Crèche {$suffix}");
        $projectEntity = new CommercialProjectEntity('Ateliers 2027', $organizationEntity, null, new DateTimeImmutable());
        $actionEntity = new CommercialActionEntity($projectEntity, 'Relancer', new DateTimeImmutable('2026-10-12'));
        $projectEntity->addAction($actionEntity);
        foreach ([$adminUserEntity, $organizationEntity, $projectEntity] as $entity) {
            $entityManager->persist($entity);
        }
        $entityManager->flush();
        $client->loginUser($adminUserEntity);

        $client->request('POST', '/commercial/actions/' . $actionEntity->getId() . '/postpone', ['_token' => 'invalid', 'dueOn' => '2026-10-19']);
        self::assertResponseStatusCodeSame(403);

        $crawler = $client->request('GET', '/commercial/projects/' . $projectEntity->getId());
        self::assertResponseIsSuccessful();
        $shortcutForms = $crawler->filterXPath('//form[@action="/commercial/actions/' . $actionEntity->getId() . '/postpone"][input[@name="dueOn"][@type="hidden"]]');
        self::assertCount(3, $shortcutForms);
        foreach ($shortcutForms as $shortcutFormNode) {
            $shortcutForm = new Crawler($shortcutFormNode);
            $submittedDate = new DateTimeImmutable($shortcutForm->filterXPath('.//input[@name="dueOn"]')->attr('value'));
            self::assertStringContainsString($submittedDate->format('d/m/Y'), $shortcutForm->filterXPath('.//button')->text());
        }
        $token = $crawler->filterXPath('//form[contains(@action, "/postpone")]/input[@name="_token"]')->attr('value');
        $client->request('POST', '/commercial/actions/' . $actionEntity->getId() . '/postpone', ['_token' => $token, 'dueOn' => '2026-10-19', 'returnTo' => 'index']);
        self::assertResponseRedirects('/commercial/projects');

        $crawler = $client->request('GET', '/commercial/projects/' . $projectEntity->getId());
        $token = $crawler->filterXPath('//form[contains(@action, "/complete")]/input[@name="_token"]')->attr('value');
        $client->request('POST', '/commercial/actions/' . $actionEntity->getId() . '/complete', ['_token' => $token, 'title' => 'Appeler la direction', 'note' => 'Réponse reçue', 'returnTo' => 'dashboard']);
        self::assertResponseRedirects('/commercial/projects');

        $crawler = $client->request('GET', '/commercial/projects/' . $projectEntity->getId());
        $correctionToken = $crawler->filterXPath('//form[contains(@action, "/completed/edit")]/input[@name="_token"]')->attr('value');
        $client->request('POST', '/commercial/actions/' . $actionEntity->getId() . '/completed/edit', ['_token' => $correctionToken, 'title' => 'Échange avec la direction', 'note' => 'Compte rendu corrigé', 'occurredOn' => '2026-10-10']);
        self::assertResponseRedirects();

        $client->request('POST', '/commercial/actions/' . $actionEntity->getId() . '/complete', ['_token' => $token, 'note' => 'Doublon']);
        self::assertResponseStatusCodeSame(409);

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $savedActionEntity = $entityManager->find(CommercialActionEntity::class, $actionEntity->getId());
        self::assertInstanceOf(CommercialActionEntity::class, $savedActionEntity);
        self::assertSame('2026-10-19', $savedActionEntity->getDueOn()->format('Y-m-d'));
        self::assertSame(CommercialActionEntity::STATUS_DONE, $savedActionEntity->getStatus());
        self::assertSame('Échange avec la direction', $savedActionEntity->getTitle());
        self::assertCount(2, $savedActionEntity->getProject()->getEvents());
        $completedEvents = $savedActionEntity->getProject()->getEvents()->filter(static fn ($eventEntity): bool => 'action_completed' === $eventEntity->getType());
        self::assertCount(1, $completedEvents);
        self::assertSame('Compte rendu corrigé', $completedEvents->first()->getContent());
        self::assertSame('2026-10-10', $completedEvents->first()->getOccurredAt()->format('Y-m-d'));
    }

    public function testOpenActionCanBeEditedWithoutLosingItsHistory(): void
    {
        $client = static::createClient();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(5));
        $adminUserEntity = (new AdminUserEntity())->setEmail("action-{$suffix}@example.test")->setPassword('unused');
        $organizationEntity = (new OrganizationEntity())->setName("Crèche {$suffix}");
        $projectEntity = new CommercialProjectEntity('Ateliers', $organizationEntity, null, new DateTimeImmutable());
        $actionEntity = new CommercialActionEntity($projectEntity, 'Premier appel', new DateTimeImmutable('2026-10-12'));
        $projectEntity->addAction($actionEntity);
        foreach ([$adminUserEntity, $organizationEntity, $projectEntity] as $entity) {
            $entityManager->persist($entity);
        }
        $entityManager->flush();
        $client->loginUser($adminUserEntity);

        $crawler = $client->request('GET', '/commercial/projects/' . $projectEntity->getId());
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('commercial-action-edit-' . $actionEntity->getId(), (string) $client->getResponse()->getContent());
        $editForm = $crawler->filterXPath('//form[@action="/commercial/actions/' . $actionEntity->getId() . '/edit"]')->form();
        $editForm['title'] = 'Appeler la direction';
        $editForm['details'] = 'Proposer trois dates';
        $editForm['dueOn'] = '2026-10-16';
        $client->submit($editForm);
        self::assertResponseRedirects();

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $savedActionEntity = $entityManager->find(CommercialActionEntity::class, $actionEntity->getId());
        self::assertInstanceOf(CommercialActionEntity::class, $savedActionEntity);
        self::assertSame('Appeler la direction', $savedActionEntity->getTitle());
        self::assertSame('Proposer trois dates', $savedActionEntity->getDetails());
        self::assertSame('2026-10-16', $savedActionEntity->getDueOn()->format('Y-m-d'));
        self::assertSame('action_edited', $savedActionEntity->getProject()->getEvents()->last()->getType());
    }

    public function testActionFormAcceptsAnIndicativeTime(): void
    {
        $client = static::createClient();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(5));
        $adminUserEntity = (new AdminUserEntity())->setEmail("action-time-{$suffix}@example.test")->setPassword('unused');
        $organizationEntity = (new OrganizationEntity())->setName("Crèche {$suffix}");
        $projectEntity = new CommercialProjectEntity('Appels', $organizationEntity, null, new DateTimeImmutable());
        $actionEntity = new CommercialActionEntity($projectEntity, 'Relancer', new DateTimeImmutable('2026-10-21'));
        $projectEntity->addAction($actionEntity);
        foreach ([$adminUserEntity, $organizationEntity, $projectEntity] as $entity) {
            $entityManager->persist($entity);
        }
        $entityManager->flush();
        $client->loginUser($adminUserEntity);

        $crawler = $client->request('GET', '/commercial/projects/' . $projectEntity->getId());
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filterXPath('//form[@action="/commercial/actions/' . $actionEntity->getId() . '/edit"]//input[@name="dueTime"]'));
        $editForm = $crawler->filterXPath('//form[@action="/commercial/actions/' . $actionEntity->getId() . '/edit"]')->form();
        $editForm['dueTime'] = '14:00';
        $client->submit($editForm);
        self::assertResponseRedirects();

        $entityManager->clear();
        $savedActionEntity = $entityManager->find(CommercialActionEntity::class, $actionEntity->getId());
        self::assertSame('14:00', $savedActionEntity->getDueTime());

        $crawler = $client->request('GET', '/commercial/projects/' . $projectEntity->getId());
        self::assertStringContainsString('vers 14 h', (string) $client->getResponse()->getContent());
        $editToken = $crawler->filterXPath('//form[@action="/commercial/actions/' . $actionEntity->getId() . '/edit"]//input[@name="_token"]')->attr('value');
        $client->request('POST', '/commercial/actions/' . $actionEntity->getId() . '/edit', ['_token' => $editToken, 'title' => 'Relancer', 'dueOn' => '2026-10-21', 'dueTime' => '24:00']);
        self::assertResponseStatusCodeSame(422);

        $crawler = $client->request('GET', '/commercial/projects/' . $projectEntity->getId());
        $postponeToken = $crawler->filterXPath('//form[contains(@action, "/postpone")]/input[@name="_token"]')->attr('value');
        $client->request('POST', '/commercial/actions/' . $actionEntity->getId() . '/postpone', ['_token' => $postponeToken, 'dueOn' => '2026-10-22']);
        self::assertResponseRedirects();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        self::assertSame('14:00', $entityManager->find(CommercialActionEntity::class, $actionEntity->getId())->getDueTime());

        $crawler = $client->request('GET', '/commercial/projects/' . $projectEntity->getId());
        $editForm = $crawler->filterXPath('//form[@action="/commercial/actions/' . $actionEntity->getId() . '/edit"]')->form();
        $editForm['dueTime'] = '';
        $client->submit($editForm);
        self::assertResponseRedirects();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        self::assertNull($entityManager->find(CommercialActionEntity::class, $actionEntity->getId())->getDueTime());

        $crawler = $client->request('GET', '/commercial/projects/' . $projectEntity->getId());
        $createForm = $crawler->filterXPath('//form[@action="/commercial/projects/' . $projectEntity->getId() . '/actions"]')->form();
        $createForm['title'] = 'Préparer le rappel';
        $createForm['dueOn'] = '2026-10-23';
        $createForm['dueTime'] = '09:30';
        $client->submit($createForm);
        self::assertResponseRedirects();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $createdActionEntity = $entityManager->getRepository(CommercialActionEntity::class)->findOneBy(['project' => $projectEntity, 'title' => 'Préparer le rappel']);
        self::assertInstanceOf(CommercialActionEntity::class, $createdActionEntity);
        self::assertSame('09:30', $createdActionEntity->getDueTime());
    }
}
