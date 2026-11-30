<?php

declare(strict_types=1);

namespace App\Tests\Functional\Application\Controller;

use App\Infrastructure\Doctrine\Entity\AdminUserEntity;
use App\Kernel;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\KernelInterface;

final class AdminSessionSecurityTest extends WebTestCase
{
    /** @param array<string, mixed> $options */
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new Kernel($options['environment'] ?? 'test', $options['debug'] ?? true);
    }

    public function testDisablingAnAdminRevokesItsExistingSession(): void
    {
        $client = self::createClient(['environment' => 'test']);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $adminUserEntity = (new AdminUserEntity())->setEmail('session-security-' . bin2hex(random_bytes(6)) . '@example.test')->setPassword('unused');
        $entityManager->persist($adminUserEntity);
        $entityManager->flush();
        $adminId = $adminUserEntity->getId();
        $client->loginUser($adminUserEntity);
        $client->request('GET', '/');
        self::assertResponseRedirects('/commercial/projects');

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $adminUserEntity = $entityManager->find(AdminUserEntity::class, $adminId);
        self::assertNotNull($adminUserEntity);
        $adminUserEntity->setActive(false);
        $entityManager->flush();
        try {
            $client->request('GET', '/');
            self::assertResponseRedirects('/login');
            $client->followRedirect();
            self::assertResponseIsSuccessful();
        } finally {
            $entityManager = self::getContainer()->get(EntityManagerInterface::class);
            $adminUserEntity = $entityManager->find(AdminUserEntity::class, $adminId);
            $entityManager->remove($adminUserEntity);
            $entityManager->flush();
        }
    }
}
