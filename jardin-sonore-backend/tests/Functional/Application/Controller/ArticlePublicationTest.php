<?php

declare(strict_types=1);

namespace App\Tests\Functional\Application\Controller;

use App\Infrastructure\Doctrine\Entity\AdminUserEntity;
use App\Infrastructure\Doctrine\Entity\ArticleEntity;
use App\Kernel;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\KernelInterface;

final class ArticlePublicationTest extends WebTestCase
{
    public function testPublicListFormattingIsSanitizedWithoutLosingPlainItems(): void
    {
        $client = static::createClient();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $article = new ArticleEntity();
        $article->title = 'Formatted list';
        $article->slug = 'formatted-list-' . bin2hex(random_bytes(6));
        $article->published = true;
        $article->publishedAt = $article->updatedAt;
        $article->blocks = [['kind' => 'list', 'items' => ['<strong>Music</strong><script>alert(1)</script>', '**Plain Markdown**']]];
        $entityManager->persist($article);
        $entityManager->flush();

        $client->request('GET', '/api/articles/' . $article->slug);
        self::assertResponseIsSuccessful();
        $payload = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertStringContainsString('<strong>Music</strong>', $payload['blocks'][0]['itemsHtml'][0]);
        self::assertStringNotContainsString('<script', $payload['blocks'][0]['itemsHtml'][0]);
        self::assertNull($payload['blocks'][0]['itemsHtml'][1]);
    }

    /** @param array<string, mixed> $options */
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new Kernel($options['environment'] ?? 'test', $options['debug'] ?? true);
    }

    public function testPublishedArticleCanBeReadAndWithdrawn(): void
    {
        $client = static::createClient();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $adminUserEntity = (new AdminUserEntity())
            ->setEmail('article-form-' . bin2hex(random_bytes(5)) . '@example.test')
            ->setPassword('unused');
        $entityManager->persist($adminUserEntity);
        $entityManager->flush();
        $client->loginUser($adminUserEntity);

        $crawler = $client->request('GET', '/editorial/articles/new');
        self::assertResponseIsSuccessful();
        $token = $crawler->filterXPath('//input[@name="article[_token]"]')->attr('value');
        $client->request('POST', '/editorial/articles/new', ['article' => [
            '_token' => $token, 'title' => 'Temps musical', 'summary' => 'Une réflexion',
            'sources' => [['label' => 'Un livre — son auteur', 'url' => '']],
            'coverImage' => 'http://localhost:3000/images/cover.webp',
            'blocks' => [['kind' => 'split', 'text' => 'Présence musicale', 'image' => 'http://localhost:8080/uploads/image.webp', 'alt' => 'Instruments']],
        ]]);
        self::assertResponseRedirects();
        $detail = $client->getResponse()->headers->get('Location');
        self::assertIsString($detail);
        $crawler = $client->followRedirect();
        self::assertResponseIsSuccessful();
        $preview = $crawler->filterXPath('//*[@data-article]');
        $client->request('POST', '/editorial/article-preview', [
            '_token' => $preview->attr('data-token'),
            'payload' => $preview->attr('data-article'),
        ]);
        self::assertResponseRedirects();
        parse_str((string) parse_url((string) $client->getResponse()->headers->get('Location'), PHP_URL_QUERY), $previewQuery);
        $client->request('GET', '/api/articles/preview/' . $previewQuery['key']);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Temps musical', (string) $client->getResponse()->getContent());
        $crawler = $client->request('GET', $detail);
        $client->submit($crawler->filterXPath('//form[contains(@action,"/publish")]')->form());
        self::assertResponseRedirects();
        $catalog = $client->request('GET', '/editorial/articles?query=Temps&state=published&sort=title&direction=asc');
        self::assertResponseIsSuccessful();
        self::assertGreaterThan(0, $catalog->filterXPath('//tr[@data-controller="catalog-row"]')->count());
        self::assertCount(1, $catalog->filterXPath('//nav[contains(@class,"internal-primary-nav")]/a[@data-nav-group-key="articles"]'));
        $id = basename($detail);
        $publicPath = "/api/articles/temps-musical-{$id}";
        $client->request('GET', $publicPath);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Temps musical', (string) $client->getResponse()->getContent());
        $crawler = $client->request('GET', $detail);
        $client->submit($crawler->filterXPath('//form[contains(@action,"/withdraw")]')->form());
        $client->request('GET', $publicPath);
        self::assertResponseStatusCodeSame(404);
    }
}
