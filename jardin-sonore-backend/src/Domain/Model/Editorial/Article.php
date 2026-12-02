<?php

declare(strict_types=1);

namespace App\Domain\Model\Editorial;

use DateTimeImmutable;
use DomainException;

final class Article
{
    /**
     * @param list<array<string, mixed>>  $blocks
     * @param list<array<string, string>> $sources
     */
    public function __construct(
        public private(set) ?int $id,
        public private(set) string $title,
        public private(set) ?string $slug,
        public private(set) string $summary,
        public private(set) string $type,
        public private(set) string $author,
        public private(set) array $blocks,
        public private(set) array $sources,
        public private(set) ?string $coverImage,
        public private(set) ?string $coverAlt,
        public private(set) ?string $seoTitle,
        public private(set) ?string $seoDescription,
        public private(set) bool $published,
        public private(set) ?DateTimeImmutable $publishedAt,
        public private(set) DateTimeImmutable $updatedAt,
    ) {
    }

    public static function draft(string $author, DateTimeImmutable $now): self
    {
        return new self(null, '', null, '', 'article', $author, [], [], null, null, null, null, false, null, $now);
    }

    /**
     * @param list<array<string, mixed>>  $blocks
     * @param list<array<string, string>> $sources
     */
    public function revise(
        string $title,
        string $summary,
        array $blocks,
        array $sources,
        ?string $coverImage,
        ?string $coverAlt,
        ?string $seoTitle,
        ?string $seoDescription,
        DateTimeImmutable $now,
    ): self {
        $revision = clone $this;
        $revision->title = trim($title);
        $revision->summary = trim($summary);
        $revision->blocks = $blocks;
        $revision->sources = $sources;
        $revision->coverImage = $coverImage;
        $revision->coverAlt = $coverAlt;
        $revision->seoTitle = $seoTitle;
        $revision->seoDescription = $seoDescription;
        $revision->updatedAt = $now;
        if ($revision->published) {
            $revision->publish($revision->slug ?? '', $now);
        }

        return $revision;
    }

    public function publish(string $candidateSlug, DateTimeImmutable $now): void
    {
        if ('' === trim($this->title) || '' === trim($this->summary) || !$this->hasReadableContent()) {
            throw new DomainException('article.publication.incomplete');
        }

        if (null === $this->slug && 1 !== preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $candidateSlug)) {
            throw new DomainException('article.publication.invalid_slug');
        }

        $this->slug ??= $candidateSlug;
        $this->publishedAt ??= $now;
        $this->updatedAt = $now;
        $this->published = true;
    }

    public function withdraw(DateTimeImmutable $now): void
    {
        $this->published = false;
        $this->updatedAt = $now;
    }

    private function hasReadableContent(): bool
    {
        foreach ($this->blocks as $block) {
            $items = 'list' === ($block['kind'] ?? null) ? ($block['items'] ?? []) : [$block['text'] ?? ''];
            foreach ($items as $item) {
                if (is_string($item) && '' !== trim(strip_tags($item))) {
                    return true;
                }
            }
        }

        return false;
    }
}
