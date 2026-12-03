<?php

declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Entity;

use DateTimeImmutable;

final class ArticleEntity
{
    public ?int $id = null;
    public ?string $mcpRequestId = null;
    public ?string $mcpRequestHash = null;
    public string $title = '';
    public ?string $slug = null;
    public string $summary = '';
    public string $type = 'article';
    public string $author = '';
    /** @var list<array<string, mixed>> */
    public array $blocks = [];
    /** @var list<array<string, string>> */
    public array $sources = [];
    public ?string $coverImage = null;
    public ?string $coverAlt = null;
    public ?string $seoTitle = null;
    public ?string $seoDescription = null;
    public bool $published = false;
    public ?DateTimeImmutable $publishedAt = null;
    public DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
