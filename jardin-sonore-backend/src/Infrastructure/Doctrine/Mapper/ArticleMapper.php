<?php

declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Mapper;

use App\Domain\Model\Editorial\Article;
use App\Infrastructure\Doctrine\Entity\ArticleEntity;

final class ArticleMapper
{
    public function toDomain(ArticleEntity $entity): Article
    {
        return new Article(
            id: $entity->id,
            title: $entity->title,
            slug: $entity->slug,
            summary: $entity->summary,
            type: $entity->type,
            author: $entity->author,
            blocks: $entity->blocks,
            sources: $entity->sources,
            coverImage: $entity->coverImage,
            coverAlt: $entity->coverAlt,
            seoTitle: $entity->seoTitle,
            seoDescription: $entity->seoDescription,
            published: $entity->published,
            publishedAt: $entity->publishedAt,
            updatedAt: $entity->updatedAt,
        );
    }

    public function toEntity(Article $article, ArticleEntity $entity): ArticleEntity
    {
        $entity->title = $article->title;
        $entity->slug = $article->slug;
        $entity->summary = $article->summary;
        $entity->type = $article->type;
        $entity->author = $article->author;
        $entity->blocks = $article->blocks;
        $entity->sources = $article->sources;
        $entity->coverImage = $article->coverImage;
        $entity->coverAlt = $article->coverAlt;
        $entity->seoTitle = $article->seoTitle;
        $entity->seoDescription = $article->seoDescription;
        $entity->published = $article->published;
        $entity->publishedAt = $article->publishedAt;
        $entity->updatedAt = $article->updatedAt;

        return $entity;
    }
}
