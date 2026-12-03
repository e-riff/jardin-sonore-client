<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Mailing;

use App\Application\Mailing\MailingArticleBlockResolver;
use App\Domain\Model\Editorial\Article;
use App\Domain\Repository\ArticleRepositoryInterface;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class MailingArticleBlockResolverTest extends TestCase
{
    public function testPublishedArticleProducesSnapshotWithoutCopyingSummary(): void
    {
        $article = new Article(12, 'Le rythme', 'le-rythme', 'Résumé différent', 'article', 'Auteur', [], [], 'https://example.test/cover.webp', 'Tambour', null, null, true, new DateTimeImmutable(), new DateTimeImmutable());
        $repository = $this->createMock(ArticleRepositoryInterface::class);
        $repository->expects(self::exactly(2))->method('getById')->with(12)->willReturn($article);
        $resolver = new MailingArticleBlockResolver($repository, 'https://jardin.test/');
        $snapshot = $resolver->resolve(12, true);
        self::assertSame('https://jardin.test/articles/le-rythme', $snapshot['articleUrl']);
        self::assertSame('Le rythme', $snapshot['articleTitle']);
        self::assertSame('https://example.test/cover.webp', $snapshot['coverImage']);
        self::assertArrayNotHasKey('text', $snapshot);
        self::assertNull($resolver->resolve(12, false)['coverImage']);
    }

    public function testWithdrawnArticleCannotBeSelected(): void
    {
        $repository = $this->createMock(ArticleRepositoryInterface::class);
        $repository->expects(self::once())->method('getById')->with(12)->willReturn(Article::draft('Auteur', new DateTimeImmutable()));
        $this->expectException(InvalidArgumentException::class);
        (new MailingArticleBlockResolver($repository, 'https://jardin.test'))->resolve(12, true);
    }
}
