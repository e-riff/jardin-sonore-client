<?php

declare(strict_types=1);

namespace App\Application\Mailing;

use App\Domain\Repository\ArticleRepositoryInterface;
use InvalidArgumentException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class MailingArticleBlockResolver
{
    public function __construct(
        private ArticleRepositoryInterface $articleRepository,
        #[Autowire('%app.portal.public_base_url%')] private string $siteUrl,
    ) {
    }

    /** @return array<string, mixed> */
    public function resolve(int $articleId, bool $showCover): array
    {
        $article = $this->articleRepository->getById($articleId);
        if (null === $article || !$article->published || null === $article->slug) {
            throw new InvalidArgumentException('mailing.form.article_unavailable');
        }

        return [
            'articleId' => $articleId,
            'articleTitle' => $article->title,
            'articleUrl' => rtrim($this->siteUrl, '/') . '/articles/' . rawurlencode($article->slug),
            'showCover' => $showCover,
            'coverImage' => $showCover ? $article->coverImage : null,
            'coverAlt' => $showCover ? $article->coverAlt : null,
        ];
    }
}
