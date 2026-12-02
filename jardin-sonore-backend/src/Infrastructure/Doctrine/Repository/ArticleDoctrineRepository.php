<?php

declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Repository;

use App\Application\Backoffice\TableSort;
use App\Domain\Model\Editorial\Article;
use App\Domain\Repository\ArticleRepositoryInterface;
use App\Infrastructure\Doctrine\Entity\ArticleEntity;
use App\Infrastructure\Doctrine\Mapper\ArticleMapper;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use LogicException;

/** @extends ServiceEntityRepository<ArticleEntity> */
final class ArticleDoctrineRepository extends ServiceEntityRepository implements ArticleRepositoryInterface
{
    public function __construct(ManagerRegistry $registry, private readonly ArticleMapper $articleMapper)
    {
        parent::__construct($registry, ArticleEntity::class);
    }

    /** @return list<array{id: int, title: string, published: bool, updatedAt: DateTimeImmutable}> */
    public function searchCatalog(string $query, string $state, TableSort $sort): array
    {
        $builder = $this->createQueryBuilder('article')
            ->select('article.id, article.title, article.published, article.updatedAt');
        if ('' !== $query) {
            $builder->andWhere($builder->expr()->like('article.title', ':query'))->setParameter('query', "%{$query}%");
        }
        if (in_array($state, ['draft', 'published'], true)) {
            $builder->andWhere('article.published = :published')->setParameter('published', 'published' === $state);
        }

        return $builder->orderBy("article.{$sort->column}", $sort->direction)
            ->addOrderBy('article.id', 'DESC')->getQuery()->getArrayResult();
    }

    public function getById(int $id): ?Article
    {
        $entity = $this->find($id);

        return null === $entity ? null : $this->articleMapper->toDomain($entity);
    }

    public function getPublishedBySlug(string $slug): ?Article
    {
        $entity = $this->findOneBy(['slug' => $slug, 'published' => true]);

        return null === $entity ? null : $this->articleMapper->toDomain($entity);
    }

    /** @return list<array{title: string, slug: string, summary: string, coverImage: ?string, coverAlt: ?string, publishedAt: string, updatedAt: string}> */
    public function publishedPage(int $page, int $size): array
    {
        $rows = $this->createQueryBuilder('article')
            ->select('article.title, article.slug, article.summary, article.coverImage, article.coverAlt, article.publishedAt, article.updatedAt')
            ->where('article.published = true')
            ->orderBy('article.publishedAt', 'DESC')
            ->addOrderBy('article.id', 'DESC')
            ->setFirstResult(($page - 1) * $size)
            ->setMaxResults($size)
            ->getQuery()->getArrayResult();
        foreach ($rows as &$row) {
            $row['publishedAt'] = $row['publishedAt']->format(DATE_ATOM);
            $row['updatedAt'] = $row['updatedAt']->format(DATE_ATOM);
        }

        return $rows;
    }

    public function deleteArticle(int $id): void
    {
        $entity = $this->find($id);
        if (null !== $entity) {
            $manager = $this->getEntityManager();
            $manager->remove($entity);
            $manager->flush();
        }
    }

    public function save(Article $article): Article
    {
        $entity = null === $article->id ? new ArticleEntity() : $this->find($article->id);
        if (null === $entity) {
            throw new LogicException('Article no longer exists.');
        }

        $this->articleMapper->toEntity($article, $entity);
        $manager = $this->getEntityManager();
        $manager->persist($entity);
        $manager->flush();

        return $this->articleMapper->toDomain($entity);
    }
}
