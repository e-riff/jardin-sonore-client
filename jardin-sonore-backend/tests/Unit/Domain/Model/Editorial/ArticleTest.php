<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model\Editorial;

use App\Domain\Model\Editorial\Article;
use DateTimeImmutable;
use DomainException;
use PHPUnit\Framework\TestCase;

final class ArticleTest extends TestCase
{
    public function testIncompleteDraftCannotBePublished(): void
    {
        $now = new DateTimeImmutable();
        $article = Article::draft('Emeric', $now);
        $this->expectException(DomainException::class);
        $article->publish('premier-article', $now);
    }

    public function testSlugAndFirstPublicationSurviveRevisionWithdrawalAndRepublication(): void
    {
        $first = new DateTimeImmutable('2026-12-01');
        $later = new DateTimeImmutable('2026-12-02');
        $blocks = [['kind' => 'text', 'text' => 'Un récit de séance.']];
        $article = Article::draft('Emeric', $first)->revise('Premier titre', 'Résumé', $blocks, [], null, null, null, null, $first);
        $article->publish('premier-titre', $first);
        $article = $article->revise('Autre titre', 'Résumé', $blocks, [], null, null, null, null, $later);
        $article->withdraw($later);
        self::assertFalse($article->published);
        $article->publish('autre-titre', $later);
        self::assertSame('premier-titre', $article->slug);
        self::assertSame($first, $article->publishedAt);
        self::assertSame($later, $article->updatedAt);
    }
}
