<?php

declare(strict_types=1);

namespace App\Application\Mcp;

use App\Application\Storage\MailingIntroImageStorageInterface;
use App\Domain\Model\Editorial\Article;
use App\Infrastructure\Doctrine\Entity\ArticleEntity;
use App\Infrastructure\Doctrine\Mapper\ArticleMapper;
use App\Infrastructure\Doctrine\Repository\ArticleDoctrineRepository;
use DateTimeImmutable;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RequestStack;
use Throwable;

final readonly class ArticleMcpManager
{
    public function __construct(
        private ArticleDoctrineRepository $repository,
        private EntityManagerInterface $entityManager,
        private ArticleMcpInput $input,
        private ArticleMapper $articleMapper,
        private McpImagePayload $imagePayload,
        private MailingIntroImageStorageInterface $imageStorage,
        private RequestStack $requestStack,
    ) {
    }

    /** @param array<string, mixed> $arguments
     * @return list<array<string, mixed>>
     */
    public function search(array $arguments): array
    {
        ArticleMcpInput::assertKeys($arguments, ['query', 'state', 'limit']);
        $query = ArticleMcpInput::text($arguments['query'] ?? '', 'query', 200);
        $state = $arguments['state'] ?? 'all';
        $limit = $arguments['limit'] ?? 20;
        if (!in_array($state, ['all', 'draft', 'published'], true) || !is_int($limit) || 1 > $limit || 50 < $limit) {
            throw new InvalidArgumentException('Invalid article state or limit.');
        }
        $builder = $this->repository->createQueryBuilder('article');
        if ('' !== $query) {
            $builder->andWhere($builder->expr()->orX($builder->expr()->like('article.title', ':query'), $builder->expr()->like('article.summary', ':query')))->setParameter('query', "%{$query}%");
        }
        if ('all' !== $state) {
            $builder->andWhere($builder->expr()->eq('article.published', ':published'))->setParameter('published', 'published' === $state);
        }
        $articles = $builder->orderBy('article.updatedAt', 'DESC')->addOrderBy('article.id', 'DESC')->setMaxResults($limit)->getQuery()->getResult();

        return array_map(static fn (ArticleEntity $article): array => [
            'articleId' => $article->id,
            'title' => $article->title,
            'slug' => $article->slug,
            'summary' => $article->summary,
            'author' => $article->author,
            'published' => $article->published,
            'editable' => !$article->published,
            'updatedAt' => $article->updatedAt->format(DATE_ATOM),
        ], $articles);
    }

    /** @return array<string, mixed> */
    public function get(int $id): array
    {
        $article = $this->find($id);
        $this->entityManager->refresh($article);

        return $this->view($article);
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function create(array $arguments): array
    {
        ArticleMcpInput::assertKeys($arguments, ['requestId', ...ArticleMcpInput::FIELDS]);
        $requestId = ArticleMcpInput::text($arguments['requestId'] ?? null, 'requestId', 100, true);
        unset($arguments['requestId']);
        $values = $this->input->normalize($arguments);
        ksort($values);
        $requestHash = hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
        $requestKey = hash('sha256', $requestId);
        $connection = $this->entityManager->getConnection();
        $lockName = hash('sha256', 'article-create:' . $requestId);
        if (1 !== (int) $connection->fetchOne('SELECT GET_LOCK(?, 10)', [$lockName])) {
            throw new RuntimeException('Unable to lock article creation.');
        }
        try {
            return $this->entityManager->wrapInTransaction(function (EntityManagerInterface $manager) use ($requestKey, $requestHash, $values): array {
                $existing = $this->repository->findOneBy(['mcpRequestId' => $requestKey]);
                if (null !== $existing) {
                    $manager->refresh($existing, LockMode::PESSIMISTIC_WRITE);
                    if ($existing->mcpRequestHash !== $requestHash) {
                        throw new InvalidArgumentException('requestId already belongs to a different creation payload.');
                    }

                    return $this->view($existing);
                }
                $article = new ArticleEntity();
                $article->mcpRequestId = $requestKey;
                $article->mcpRequestHash = $requestHash;
                $this->apply($article, $values);
                $manager->persist($article);
                $manager->flush();

                return $this->view($article);
            });
        } finally {
            try {
                $connection->fetchOne('SELECT RELEASE_LOCK(?)', [$lockName]);
            } catch (Throwable) {
                $connection->close();
            }
        }
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function update(int $id, array $arguments): array
    {
        ArticleMcpInput::assertKeys($arguments, ['revision', ...ArticleMcpInput::FIELDS]);
        $revision = ArticleMcpInput::text($arguments['revision'] ?? null, 'revision', 64, true);
        unset($arguments['revision']);
        $values = $this->input->normalize($arguments);

        return $this->change($id, $revision, function (ArticleEntity $article) use ($values): void {
            if ($article->published) {
                throw new InvalidArgumentException('Published articles cannot be edited. Withdraw the article explicitly first.');
            }
            $this->apply($article, $values);
        });
    }

    /** @return array<string, mixed> */
    public function withdraw(int $id, string $revision): array
    {
        return $this->change($id, $revision, function (ArticleEntity $article): void {
            $domainArticle = $this->articleMapper->toDomain($article);
            $domainArticle->withdraw(new DateTimeImmutable());
            $this->articleMapper->toEntity($domainArticle, $article);
        });
    }

    /** @return array{url: string} */
    public function upload(string $base64, string $filename): array
    {
        $request = $this->requestStack->getCurrentRequest() ?? throw new RuntimeException('An HTTP request is required for article image URLs.');
        $filename = ArticleMcpInput::text($filename, 'filename', 255, true);
        $path = $this->imagePayload->withUploadedFile($base64, $filename, fn (UploadedFile $file): string => $this->imageStorage->store($file));

        return ['url' => $request->getSchemeAndHttpHost() . '/' . $path];
    }

    /** @param callable(ArticleEntity): void $operation
     * @return array<string, mixed>
     */
    private function change(int $id, string $revision, callable $operation): array
    {
        return $this->entityManager->wrapInTransaction(function (EntityManagerInterface $manager) use ($id, $revision, $operation): array {
            $article = $this->find($id);
            $manager->refresh($article, LockMode::PESSIMISTIC_WRITE);
            if (!hash_equals($this->revision($article), $revision)) {
                throw new InvalidArgumentException('Article changed since it was read. Read it again before writing.');
            }
            $operation($article);
            $manager->flush();

            return $this->view($article);
        });
    }

    /** @param array<string, mixed> $values */
    private function apply(ArticleEntity $article, array $values): void
    {
        if (null !== $article->slug && array_key_exists('slug', $values) && $values['slug'] !== $article->slug) {
            throw new InvalidArgumentException('An assigned article slug is permanent.');
        }
        if (isset($values['slug']) && $values['slug'] !== $article->slug) {
            $existing = $this->repository->findOneBy(['slug' => $values['slug']]);
            if (null !== $existing && $existing->id !== $article->id) {
                throw new InvalidArgumentException('Article slug is already in use.');
            }
        }
        $content = array_replace($this->content($article), $values);
        $domainArticle = new Article(
            id: $article->id,
            title: $content['title'],
            slug: $content['slug'],
            summary: $content['summary'],
            type: $content['type'],
            author: $content['author'],
            blocks: $content['blocks'],
            sources: $content['sources'],
            coverImage: $content['coverImage'],
            coverAlt: $content['coverAlt'],
            seoTitle: $content['seoTitle'],
            seoDescription: $content['seoDescription'],
            published: false,
            publishedAt: $article->publishedAt,
            updatedAt: new DateTimeImmutable(),
        );
        $this->articleMapper->toEntity($domainArticle, $article);
    }

    private function find(int $id): ArticleEntity
    {
        if (1 > $id) {
            throw new InvalidArgumentException('Invalid article ID.');
        }

        return $this->repository->find($id) ?? throw new InvalidArgumentException('Article not found.');
    }

    /** @return array<string, mixed> */
    private function view(ArticleEntity $article): array
    {
        $view = $this->content($article);
        $view['blocks'] = array_map(static function (array $block): array {
            // Backoffice forms persist empty fields shared by all block types.
            $fields = match ($block['kind'] ?? null) {
                'text', 'heading' => ['kind', 'text'],
                'image' => ['kind', 'image', 'alt'],
                'split' => ['kind', 'text', 'image', 'alt'],
                'quote' => ['kind', 'text', 'attribution'],
                'list' => ['kind', 'items'],
                default => array_keys($block),
            };
            $block = array_intersect_key($block, array_flip($fields));
            foreach (['text', 'alt', 'attribution'] as $field) {
                if (array_key_exists($field, $block) && null === $block[$field]) {
                    $block[$field] = '';
                }
            }

            return $block;
        }, $article->blocks);

        return $view + ['revision' => $this->revision($article), 'editable' => !$article->published];
    }

    private function revision(ArticleEntity $article): string
    {
        return hash('sha256', json_encode($this->content($article), JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    private function content(ArticleEntity $article): array
    {
        $view = ['articleId' => $article->id];
        foreach (ArticleMcpInput::FIELDS as $key) {
            $view[$key] = $article->{$key};
        }

        return $view + ['published' => $article->published, 'publishedAt' => $article->publishedAt?->format(DATE_ATOM), 'updatedAt' => $article->updatedAt->format('Y-m-d\TH:i:sP')];
    }
}
