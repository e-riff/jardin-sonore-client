<?php

declare(strict_types=1);

namespace App\Application\Controller;

use App\Infrastructure\Doctrine\Repository\ArticleDoctrineRepository;
use App\Infrastructure\Mailing\NewsletterRichTextFormatter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/articles', name: 'article_api_')]
final class ArticleApiController extends AbstractController
{
    private const int PAGE_SIZE = 12;

    #[Route('', name: 'list', methods: ['GET'])]
    public function list(Request $request, ArticleDoctrineRepository $repository): JsonResponse
    {
        $page = $request->query->getInt('page', 1);
        $pages = max(1, (int) ceil($repository->count(['published' => true]) / self::PAGE_SIZE));
        if (1 > $page || $page > $pages) {
            throw $this->createNotFoundException();
        }

        return new JsonResponse(['items' => $repository->publishedPage($page, self::PAGE_SIZE), 'pages' => $pages]);
    }

    #[Route('/{slug}', name: 'detail', methods: ['GET'])]
    public function detail(string $slug, ArticleDoctrineRepository $repository, NewsletterRichTextFormatter $formatter): JsonResponse
    {
        $article = $repository->getPublishedBySlug($slug) ?? throw $this->createNotFoundException();

        $blocks = $article->blocks;
        foreach ($blocks as &$block) {
            unset($block['html']);
            unset($block['itemsHtml']);
            if ('list' === ($block['kind'] ?? null)) {
                $block['itemsHtml'] = array_map(static fn (string $item): ?string => preg_match('/<[^>]+>|&(?:#\d+|#x[0-9a-f]+|[a-z]+);/i', $item) ? $formatter->format($item)->html : null, $block['items'] ?? []);
            }
            if (isset($block['text']) && preg_match('/<[^>]+>|&(?:#\d+|#x[0-9a-f]+|[a-z]+);/i', $block['text'])) {
                $block['html'] = $formatter->format($block['text'])->html;
            }
        }
        unset($block);

        return new JsonResponse([
            'slug' => $article->slug, 'title' => $article->title, 'summary' => $article->summary,
            'author' => $article->author, 'blocks' => $blocks, 'sources' => $article->sources,
            'coverImage' => $article->coverImage, 'coverAlt' => $article->coverAlt,
            'seoTitle' => $article->seoTitle, 'seoDescription' => $article->seoDescription,
            'publishedAt' => $article->publishedAt?->format(DATE_ATOM), 'updatedAt' => $article->updatedAt->format(DATE_ATOM),
        ]);
    }
}
