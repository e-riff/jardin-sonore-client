<?php

declare(strict_types=1);

namespace App\Application\Controller;

use App\Application\Backoffice\TableSort;
use App\Application\Form\ArticleType;
use App\Application\Storage\MailingIntroImageStorageInterface;
use App\Domain\Model\Editorial\Article;
use App\Infrastructure\Doctrine\Repository\ArticleDoctrineRepository;
use App\Infrastructure\Mailing\NewsletterRichTextFormatter;
use DateTimeImmutable;
use DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\SluggerInterface;

#[Route('/editorial/articles', name: 'editorial_article_')]
final class ArticleAdminController extends AbstractController
{
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(Request $request, ArticleDoctrineRepository $repository): Response
    {
        $query = trim($request->query->getString('query'));
        $state = $request->query->getString('state');
        $sort = TableSort::fromQuery($request->query->getString('sort'), $request->query->getString('direction'), ['title', 'published', 'updatedAt'], 'updatedAt', 'desc');

        return $this->render('article/index.html.twig', [
            'articles' => $repository->searchCatalog($query, $state, $sort),
            'query' => $query, 'state' => $state, 'sort' => $sort,
        ]);
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    #[Route('/{id}/edit', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, ArticleDoctrineRepository $repository, NewsletterRichTextFormatter $formatter, MailingIntroImageStorageInterface $imageStorage, ?int $id = null): Response
    {
        $article = null === $id ? Article::draft('Emeric RIFF', new DateTimeImmutable()) : $repository->getById($id);
        if (null === $article) {
            throw $this->createNotFoundException();
        }
        $data = [];
        foreach (['title', 'summary', 'coverImage', 'coverAlt', 'seoTitle', 'seoDescription', 'sources'] as $field) {
            $data[$field] = $article->{$field};
        }
        $data['blocks'] = $article->blocks;
        foreach ($data['blocks'] as &$block) {
            if ('list' === $block['kind']) {
                $block['text'] = implode("\n", $block['items']);
                unset($block['items']);
            }
        }
        unset($block);
        $form = $this->createForm(ArticleType::class, $data);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $values = $form->getData();
            $coverFile = $form->get('coverFile')->getData();
            if (null !== $coverFile) {
                $values['coverImage'] = $request->getSchemeAndHttpHost() . '/' . $imageStorage->store($coverFile);
            }
            $submitted = $request->request->all($form->getName());
            foreach (['blocks', 'sources'] as $collection) {
                $ordered = [];
                foreach (array_keys($submitted[$collection] ?? []) as $key) {
                    $ordered[] = $values[$collection][$key];
                }
                $values[$collection] = $ordered;
            }
            $blocks = $values['blocks'];
            foreach ($blocks as &$block) {
                if ('list' === $block['kind']) {
                    $block['items'] = preg_split('/\R/u', $formatter->format($block['text'] ?? '')->text, flags: PREG_SPLIT_NO_EMPTY) ?: [];
                    unset($block['text']);
                }
            }
            unset($block);
            try {
                $saved = $repository->save($article->revise($values['title'] ?? '', $values['summary'] ?? '', $blocks, array_values($values['sources']), $values['coverImage'], $values['coverAlt'], $values['seoTitle'], $values['seoDescription'], new DateTimeImmutable()));

                return $this->redirectToRoute('editorial_article_detail', ['id' => $saved->id], Response::HTTP_SEE_OTHER);
            } catch (DomainException $exception) {
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('article/edit.html.twig', ['form' => $form, 'article' => $article]);
    }

    #[Route('/{id}', name: 'detail', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function detail(int $id, ArticleDoctrineRepository $repository): Response
    {
        return $this->render('article/detail.html.twig', ['article' => $repository->getById($id) ?? throw $this->createNotFoundException()]);
    }

    #[Route('/{id}/{operation}', name: 'transition', requirements: ['id' => '\d+', 'operation' => 'publish|withdraw|delete'], methods: ['POST'])]
    public function transition(int $id, string $operation, Request $request, ArticleDoctrineRepository $repository, SluggerInterface $slugger): Response
    {
        if (!$this->isCsrfTokenValid("article-{$id}-{$operation}", $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $article = $repository->getById($id) ?? throw $this->createNotFoundException();
        if ('delete' === $operation) {
            $repository->deleteArticle($id);

            return $this->redirectToRoute('editorial_article_index', status: Response::HTTP_SEE_OTHER);
        }
        try {
            if ('publish' === $operation) {
                $base = $slugger->slug($article->title)->lower()->slice(0, 230)->trim('-')->toString();
                $article->publish(($base ?: 'article') . "-{$id}", new DateTimeImmutable());
            } else {
                $article->withdraw(new DateTimeImmutable());
            }
            $repository->save($article);
        } catch (DomainException $exception) {
            $this->addFlash('error', ['message' => $exception->getMessage(), 'domain' => 'article']);
        }

        return $this->redirectToRoute('editorial_article_detail', ['id' => $id], Response::HTTP_SEE_OTHER);
    }
}
