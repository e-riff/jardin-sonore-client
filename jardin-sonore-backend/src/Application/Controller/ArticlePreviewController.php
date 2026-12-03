<?php

declare(strict_types=1);

namespace App\Application\Controller;

use App\Application\Storage\MailingIntroImageStorageInterface;
use App\Infrastructure\Mailing\NewsletterRichTextFormatter;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints\Image;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class ArticlePreviewController extends AbstractController
{
    public function __construct(
        #[Autowire(service: 'cache.app')] private readonly CacheItemPoolInterface $cache,
        #[Autowire('%app.portal.public_base_url%')] private readonly string $siteUrl,
    ) {
    }

    #[Route('/editorial/article-image', name: 'editorial_image_upload', methods: ['POST'])]
    public function upload(Request $request, ValidatorInterface $validator, MailingIntroImageStorageInterface $storage): JsonResponse
    {
        if (!$this->isCsrfTokenValid('article-preview', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $file = $request->files->get('image');
        if (!$file instanceof UploadedFile) {
            return new JsonResponse(['error' => 'image_required'], 422);
        }
        $errors = $validator->validate($file, new Image(maxSize: '5M', mimeTypes: ['image/jpeg', 'image/png', 'image/webp']));
        if (0 < count($errors)) {
            return new JsonResponse(['error' => (string) $errors], 422);
        }

        return new JsonResponse(['url' => $request->getSchemeAndHttpHost() . '/' . $storage->store($file)]);
    }

    #[Route('/editorial/article-preview', name: 'editorial_preview_create', methods: ['POST'])]
    public function create(Request $request, NewsletterRichTextFormatter $formatter): Response
    {
        if (!$this->isCsrfTokenValid('article-preview', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $article = json_decode($request->request->getString('payload'), true, flags: JSON_THROW_ON_ERROR);
        foreach ($article['blocks'] as &$block) {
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
        $key = bin2hex(random_bytes(32));
        $item = $this->cache->getItem("article_preview_{$key}");
        $item->set($article)->expiresAfter(600);
        $this->cache->save($item);

        $response = $this->redirect(rtrim($this->siteUrl, '/') . "/apercu-article?key={$key}", Response::HTTP_SEE_OTHER);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    #[Route('/api/articles/preview/{key}', requirements: ['key' => '[0-9a-f]{64}'], methods: ['GET'])]
    public function read(string $key): JsonResponse
    {
        $item = $this->cache->getItem("article_preview_{$key}");
        $response = new JsonResponse($item->get(), $item->isHit() ? 200 : 404);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
