<?php

declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Model\Editorial\Article;

interface ArticleRepositoryInterface
{
    public function getById(int $id): ?Article;

    public function getPublishedBySlug(string $slug): ?Article;

    public function save(Article $article): Article;
}
