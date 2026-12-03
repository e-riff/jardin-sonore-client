<?php

declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Mcp;

use App\Application\Mcp\ArticleMcpInput;
use App\Application\Mcp\ArticleMcpManager;
use App\Application\Mcp\ArticleToolRegistry;
use App\Application\Mcp\McpImagePayload;
use App\Application\Storage\MailingIntroImageStorageInterface;
use App\Infrastructure\Doctrine\Entity\ArticleEntity;
use App\Infrastructure\Doctrine\Mapper\ArticleMapper;
use App\Infrastructure\Doctrine\Repository\ArticleDoctrineRepository;
use App\Infrastructure\Mailing\NewsletterRichTextFormatter;
use App\Kernel;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Validator\Validation;

final class ArticleMcpManagerTest extends KernelTestCase
{
    private Connection $connection;
    private EntityManagerInterface $entityManager;
    private ArticleMcpManager $manager;

    /** @param array<string, mixed> $options */
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new Kernel($options['environment'] ?? 'test', $options['debug'] ?? true);
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->connection = $this->entityManager->getConnection();
        self::assertStringEndsWith('_test', (string) $this->connection->getDatabase());
        $this->connection->beginTransaction();
        $this->manager = self::getContainer()->get(ArticleMcpManager::class);
    }

    protected function tearDown(): void
    {
        while ($this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
        parent::tearDown();
    }

    public function testCreationRetryAndMapperRoundTripKeepIdentityAndRevision(): void
    {
        $payload = $this->payload();
        $created = $this->manager->create($payload);
        self::assertFalse($created['published']);
        self::assertNull($created['publishedAt']);
        $this->entityManager->clear();
        $read = $this->manager->get($created['articleId']);
        self::assertSame($created['revision'], $read['revision']);
        self::assertSame($created['revision'], $this->manager->get($created['articleId'])['revision']);
        $replayed = $this->manager->create($payload);
        self::assertSame($created['articleId'], $replayed['articleId']);
        self::assertSame($created['revision'], $replayed['revision']);
        $repository = self::getContainer()->get(ArticleDoctrineRepository::class);
        $article = $repository->getById($created['articleId']);
        self::assertNotNull($article);
        $repository->save($article);
        self::assertSame($created['revision'], $this->manager->get($created['articleId'])['revision']);
        self::assertSame($created['articleId'], $this->manager->create($payload)['articleId']);
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM editorial_article WHERE mcp_request_id = ?', [hash('sha256', $payload['requestId'])]));
    }

    public function testDifferentPayloadCannotReuseCreationRequest(): void
    {
        $payload = $this->payload();
        $this->manager->create($payload);
        $payload['title'] = 'Another article';
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('different creation payload');
        $this->manager->create($payload);
    }

    public function testBackofficeBlocksCanBeReadAndResubmittedWithoutIrrelevantNullFields(): void
    {
        $created = $this->manager->create($this->payload());
        $entity = $this->entityManager->find(ArticleEntity::class, $created['articleId']);
        self::assertInstanceOf(ArticleEntity::class, $entity);
        $entity->blocks = [
            ['kind' => 'text', 'text' => '<strong>Music</strong>', 'image' => null, 'alt' => null, 'attribution' => null],
            ['kind' => 'quote', 'text' => 'A quotation', 'image' => null, 'alt' => null, 'attribution' => null],
        ];
        $this->entityManager->flush();
        $read = $this->manager->get($created['articleId']);
        self::assertSame(['kind' => 'text', 'text' => '<strong>Music</strong>'], $read['blocks'][0]);
        self::assertSame('', $read['blocks'][1]['attribution']);
        $updated = $this->manager->update($created['articleId'], ['revision' => $read['revision'], 'blocks' => $read['blocks']]);
        self::assertSame($read['blocks'], $updated['blocks']);
    }

    public function testUpdatesAllDraftFieldsAndInvalidatesPreviousRevision(): void
    {
        $created = $this->manager->create($this->payload());
        $updated = $this->manager->update($created['articleId'], ['revision' => $created['revision'], 'title' => 'Changed', 'author' => 'New author', 'type' => 'article', 'summary' => 'New summary', 'coverImage' => 'https://example.test/cover.webp', 'coverAlt' => 'Description', 'seoTitle' => 'Search title', 'seoDescription' => 'Search description', 'sources' => [['label' => 'Book']], 'blocks' => [['kind' => 'quote', 'text' => '<em>Quote</em>', 'attribution' => 'Author']]]);
        self::assertSame('New author', $updated['author']);
        self::assertSame('Search title', $updated['seoTitle']);
        self::assertSame('Description', $updated['coverAlt']);
        self::assertSame('<em>Quote</em>', $updated['blocks'][0]['text']);
        self::assertSame('', $updated['sources'][0]['url']);
        self::assertNotSame($created['revision'], $updated['revision']);
        $this->entityManager->clear();
        self::assertSame($updated['revision'], $this->manager->get($created['articleId'])['revision']);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('changed since it was read');
        $this->manager->update($created['articleId'], ['revision' => $created['revision'], 'title' => 'Stale']);
    }

    public function testRefreshUnderLockDetectsChangesOutsideTheIdentityMap(): void
    {
        $created = $this->manager->create($this->payload());
        $this->connection->executeStatement('UPDATE editorial_article SET title = ? WHERE id = ?', ['Other editor', $created['articleId']]);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('changed since it was read');
        $this->manager->update($created['articleId'], ['revision' => $created['revision'], 'title' => 'Stale identity map']);
    }

    public function testPublishedArticleCannotBeChanged(): void
    {
        $created = $this->manager->create($this->payload());
        $this->publish($created['articleId']);
        $published = $this->manager->get($created['articleId']);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Published articles cannot be edited');
        $this->manager->update($created['articleId'], ['revision' => $published['revision'], 'coverImage' => null, 'author' => 'Changed']);
    }

    public function testWithdrawalRetainsStableSlugAndOriginalDate(): void
    {
        $created = $this->manager->create($this->payload());
        $this->publish($created['articleId']);
        $published = $this->manager->get($created['articleId']);
        $withdrawn = $this->manager->withdraw($created['articleId'], $published['revision']);
        self::assertFalse($withdrawn['published']);
        self::assertTrue($withdrawn['editable']);
        self::assertSame($published['slug'], $withdrawn['slug']);
        self::assertSame($published['publishedAt'], $withdrawn['publishedAt']);
        self::assertNotSame($published['revision'], $withdrawn['revision']);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('permanent');
        $this->manager->update($created['articleId'], ['revision' => $withdrawn['revision'], 'slug' => 'changed-slug']);
    }

    public function testRegistryNeverExposesPublicationAndRejectsUnknownFields(): void
    {
        $registry = self::getContainer()->get(ArticleToolRegistry::class);
        self::assertSame(['create_article_draft', 'update_article_draft', 'withdraw_article', 'upload_article_image'], array_column($registry->definitions(true), 'name'));
        self::assertTrue($registry->call('create_article_draft', ['requestId' => 'unsafe', 'published' => true])['isError']);
        self::assertTrue($registry->call('get_article', ['articleId' => '1'])['isError']);
        self::assertTrue($registry->call('publish_article', ['articleId' => 1])['isError']);
    }

    public function testSearchFindsDraftsAndPublishedArticlesWithStateFilter(): void
    {
        $payload = $this->payload();
        $payload['title'] = $payload['requestId'];
        $created = $this->manager->create($payload);
        self::assertSame($created['articleId'], $this->manager->search(['query' => $payload['title'], 'state' => 'draft'])[0]['articleId']);
        self::assertSame([], $this->manager->search(['query' => $payload['title'], 'state' => 'published']));
        $this->publish($created['articleId']);
        self::assertSame($created['articleId'], $this->manager->search(['query' => $payload['title'], 'state' => 'published'])[0]['articleId']);
    }

    public function testImageUploadValidatesBytesAndReturnsPublicUrlWithoutEditingArticle(): void
    {
        $created = $this->manager->create($this->payload());
        $storage = $this->createMock(MailingIntroImageStorageInterface::class);
        $storage->expects(self::once())->method('store')->with(self::callback(static fn (UploadedFile $file): bool => 'image/png' === $file->getMimeType()))->willReturn('uploads/mailing/content/test.png');
        $requestStack = new RequestStack();
        $requestStack->push(Request::create('https://backend.example.test/mcp'));
        $manager = new ArticleMcpManager(
            self::getContainer()->get(ArticleDoctrineRepository::class),
            $this->entityManager,
            new ArticleMcpInput(new NewsletterRichTextFormatter()),
            new ArticleMapper(),
            new McpImagePayload(Validation::createValidator()),
            $storage,
            $requestStack,
        );
        $result = $manager->upload('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a0u8AAAAASUVORK5CYII=', 'image.png');
        self::assertSame('https://backend.example.test/uploads/mailing/content/test.png', $result['url']);
        self::assertSame($created['revision'], $this->manager->get($created['articleId'])['revision']);
        $this->expectException(InvalidArgumentException::class);
        $manager->upload(base64_encode('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'), 'fake.png');
    }

    /** @return array{requestId: string, title: string, summary: string, author: string, blocks: list<array<string, string>>} */
    private function payload(): array
    {
        return ['requestId' => 'article-test-' . bin2hex(random_bytes(8)), 'title' => 'Musical presence', 'summary' => 'A reflection', 'author' => 'Author', 'blocks' => [['kind' => 'text', 'text' => '<strong>Music</strong>']]];
    }

    private function publish(int $id): void
    {
        $entity = $this->entityManager->find(ArticleEntity::class, $id);
        self::assertInstanceOf(ArticleEntity::class, $entity);
        $mapper = new ArticleMapper();
        $article = $mapper->toDomain($entity);
        $article->publish("article-{$id}", $article->updatedAt);
        $mapper->toEntity($article, $entity);
        $this->entityManager->flush();
    }
}
