<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Mailing;

use App\Application\Mailing\RenderedNewsletter;
use App\Domain\Model\Editorial\Article;
use App\Domain\Model\Mailing\MailingCampaign;
use App\Domain\Model\Mailing\MailingCampaignContent;
use App\Domain\Model\Mailing\MailingCampaignType;
use App\Domain\Model\Mailing\MailingRecommendation;
use App\Domain\Model\Mailing\NewsletterAudienceFilter;
use App\Domain\Repository\ArticleRepositoryInterface;
use App\Infrastructure\Mailing\NewsletterMainTextFormatter;
use App\Infrastructure\Mailing\NewsletterRichTextFormatter;
use App\Infrastructure\Mailing\TwigNewsletterRenderer;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

final class TwigNewsletterRendererTest extends TestCase
{
    public function testItUsesTheSubtitleAsTheEmailPreheaderInsteadOfRepeatingTheSubject(): void
    {
        $renderedNewsletter = $this->renderCampaign(
            emailSubject: 'C’est la rentrée au Jardin Sonore',
            subtitle: 'Des nouvelles pour la rentrée',
            mainText: 'Une introduction qui ne doit pas être utilisée ici.',
        );

        self::assertMatchesRegularExpression('/display:none;">\s*Des nouvelles pour la rentrée/', $renderedNewsletter->html);
        self::assertDoesNotMatchRegularExpression('/display:none;">\s*C’est la rentrée au Jardin Sonore/', $renderedNewsletter->html);
    }

    public function testItUsesThePlainTextIntroductionAsTheFallbackPreheader(): void
    {
        $renderedNewsletter = $this->renderCampaign(
            emailSubject: 'Objet à ne pas répéter',
            subtitle: null,
            mainText: 'Une <strong>introduction</strong> musicale<br>pour la rentrée.',
        );

        self::assertStringContainsString('Une introduction musicale pour la rentrée.', $renderedNewsletter->html);
        self::assertStringNotContainsString('Une &lt;strong&gt;introduction&lt;/strong&gt;', $renderedNewsletter->html);
    }

    public function testItRendersOrderedBlocksWithSeveralImagesAndAnIndependentPreheader(): void
    {
        $renderedNewsletter = $this->renderCampaign(
            emailSubject: 'Objet',
            subtitle: 'Sous-titre visible',
            mainText: 'Texte de compatibilité',
            introBlocks: [
                ['id' => 'one', 'kind' => 'paragraph', 'text' => 'Un <strong>premier</strong> texte'],
                ['id' => 'two', 'kind' => 'image', 'imagePath' => 'uploads/mailing/content/one.webp', 'imageAlt' => 'Atelier musical', 'imageDecorative' => false],
                ['id' => 'three', 'kind' => 'split', 'text' => 'Un <em>second</em> texte', 'imagePath' => 'uploads/mailing/content/two.webp', 'imageAlt' => '', 'imageDecorative' => true, 'imageSide' => 'left'],
            ],
            preheader: 'Aperçu choisi',
        );

        self::assertMatchesRegularExpression('/display:none;">\s*Aperçu choisi/', $renderedNewsletter->html);
        self::assertSame('Aperçu choisi', $renderedNewsletter->preheader);
        self::assertStringContainsString('Sous-titre visible', $renderedNewsletter->html);
        self::assertStringContainsString('https://example.test/uploads/mailing/content/one.webp', $renderedNewsletter->html);
        self::assertStringContainsString('https://example.test/uploads/mailing/content/two.webp', $renderedNewsletter->html);
        self::assertLessThan(strpos($renderedNewsletter->html, 'one.webp'), strpos($renderedNewsletter->html, 'premier'));
        self::assertLessThan(strpos($renderedNewsletter->html, 'second'), strpos($renderedNewsletter->html, 'one.webp'));
        self::assertStringContainsString("Un premier texte\n\nUn second texte", $renderedNewsletter->text);
        self::assertStringNotContainsString('one.webp', $renderedNewsletter->text);
    }

    public function testNewBlocksUseFirstParagraphForAutomaticPreheader(): void
    {
        $renderedNewsletter = $this->renderCampaign(
            emailSubject: 'Objet',
            subtitle: 'Sous-titre visible',
            mainText: 'Texte de compatibilité',
            introBlocks: [['id' => 'one', 'kind' => 'paragraph', 'text' => 'Premier <strong>paragraphe</strong>']],
        );

        self::assertMatchesRegularExpression('/display:none;">\s*Premier paragraphe/', $renderedNewsletter->html);
        self::assertSame('Premier paragraphe', $renderedNewsletter->preheader);
    }

    public function testRecommendationsRenderSafeLinksAndCenteredImages(): void
    {
        $recommendation = new MailingRecommendation('Lecture', null, 'Voir <a href="https://example.test/livre">ce livre</a><script>alert(1)</script>', 1, imagePath: 'book.webp');
        $rendered = $this->renderCampaign('Objet', null, 'Texte', recommendations: [$recommendation]);
        self::assertStringContainsString('href="https://example.test/livre"', $rendered->html);
        self::assertStringContainsString('>ce livre</a>', $rendered->html);
        self::assertStringNotContainsString('alert(1)', $rendered->html);
        self::assertStringContainsString('ce livre (https://example.test/livre)', $rendered->text);
        self::assertStringNotContainsString('<a ', $rendered->text);
        self::assertStringContainsString('vertical-align:middle;', $rendered->html);
    }

    public function testSideImagesAreVerticallyCentered(): void
    {
        $rendered = $this->renderCampaign('Objet', null, 'Texte', introBlocks: [
            ['id' => 'left-image', 'kind' => 'split', 'text' => 'Texte long', 'imagePath' => 'uploads/mailing/content/side.webp', 'imageAlt' => '', 'imageDecorative' => true, 'imageSide' => 'left'],
            ['id' => 'right-image', 'kind' => 'split', 'text' => 'Texte long', 'imagePath' => 'uploads/mailing/content/side.webp', 'imageAlt' => '', 'imageDecorative' => true, 'imageSide' => 'right'],
        ]);
        self::assertDoesNotMatchRegularExpression('/class="mailing-intro-split-cell"[^>]*valign="top"/', $rendered->html);
        self::assertMatchesRegularExpression('/class="mailing-intro-split-cell"[^>]*valign="middle"[^>]*vertical-align:middle/', $rendered->html);
    }

    public function testOutreachOmitsEvenACustomBanner(): void
    {
        $content = MailingCampaignContent::fromInitialBlocks(MailingCampaignType::OUTREACH, [
            ['id' => 'p', 'kind' => 'paragraph', 'text' => 'Proposition'],
        ]);
        $rendered = $this->renderCampaign('Objet', null, '', structuredContent: $content, campaignType: MailingCampaignType::OUTREACH, bannerImagePath: 'custom.webp');

        self::assertNull($rendered->bannerImagePath);
        self::assertStringNotContainsString('<img', $rendered->html);
        self::assertStringContainsString('Proposition', $rendered->html);
    }

    public function testOutreachOnlyShowsTheRecommendationsHeading(): void
    {
        $content = MailingCampaignContent::fromArray(['version' => 1, 'sections' => [
            'proposal' => ['enabled' => true, 'blocks' => [['id' => 'p', 'kind' => 'paragraph', 'text' => 'Ateliers']]],
            'approach' => ['enabled' => true, 'blocks' => [['id' => 'a', 'kind' => 'paragraph', 'text' => 'Écoute']]],
            'recommendations' => ['enabled' => true, 'blocks' => []],
        ]]);
        $rendered = $this->renderCampaign('Objet', null, '', recommendations: [new MailingRecommendation('Livre', null, 'Lecture', 1)], structuredContent: $content, campaignType: MailingCampaignType::OUTREACH);

        foreach ([$rendered->html, $rendered->text] as $body) {
            self::assertStringNotContainsString('mailing.sections.', $body);
            self::assertStringContainsString('Ateliers', $body);
            self::assertStringContainsString('Écoute', $body);
        }
        self::assertStringContainsString('mailing.preview.email.recommendations_title', $rendered->html);
        self::assertStringContainsString('Nos recommandations', $rendered->text);
    }

    public function testNewsletterHidesDisabledSectionsInHtmlTextAndPreheader(): void
    {
        $rendered = $this->renderCampaign('Objet', null, '', recommendations: [new MailingRecommendation('Hidden book', null, 'Hidden recommendation', 1)], structuredContent: MailingCampaignContent::fromArray([
            'version' => 1,
            'sections' => [
                'editorial' => ['enabled' => false, 'blocks' => [['id' => 'e', 'kind' => 'paragraph', 'text' => 'Secret editorial']]],
                'monthly_idea' => ['enabled' => true, 'blocks' => [['id' => 'm', 'kind' => 'paragraph', 'text' => 'Visible idea']]],
                'jardin_sonore' => ['enabled' => false, 'blocks' => []],
                'recommendations' => ['enabled' => false, 'blocks' => []],
            ],
        ]));
        self::assertStringContainsString('images/mailing/default-banner.webp', $rendered->html);
        self::assertStringContainsString('Visible idea', $rendered->html);
        self::assertStringContainsString('Visible idea', $rendered->text);
        self::assertSame('Visible idea', $rendered->preheader);
        foreach ([$rendered->html, $rendered->text] as $body) {
            self::assertStringNotContainsString('Secret editorial', $body);
            self::assertStringNotContainsString('Hidden book', $body);
            self::assertStringNotContainsString('Contact us', $body);
        }
    }

    public function testPublishedArticleUsesItsSnapshotAndOwnIntroductionWithoutNestedLinks(): void
    {
        $article = new Article(12, 'Titre actuel', 'nouveau-slug', 'Résumé ignoré', 'article', 'Auteur', [], [], null, null, null, null, true, new DateTimeImmutable(), new DateTimeImmutable());
        $repository = $this->createMock(ArticleRepositoryInterface::class);
        $repository->method('getById')->with(12)->willReturn($article);
        $rendered = $this->renderCampaign('Objet', null, 'Compatibilité', introBlocks: [
            ['id' => 'a', 'kind' => 'article', 'text' => 'Introduction <a href="https://example.test/source">source</a>', 'articleId' => 12, 'articleTitle' => 'Titre choisi', 'articleUrl' => 'https://example.test/articles/choisi', 'showCover' => true, 'coverImage' => 'https://example.test/cover.webp', 'coverAlt' => 'Tambour'],
        ], articleRepository: $repository);
        self::assertStringContainsString('Titre choisi', $rendered->html);
        self::assertStringContainsString('alt="Tambour"', $rendered->html);
        self::assertStringContainsString('https://example.test/articles/choisi', $rendered->text);
        self::assertStringNotContainsString('Résumé ignoré', $rendered->html);
        self::assertStringNotContainsString('nouveau-slug', $rendered->html);
        self::assertDoesNotMatchRegularExpression('~<a[^>]*>[^<]*<a~', $rendered->html);
    }

    public function testEditorialBlocksRenderSemanticHtmlAndPlainTextSafely(): void
    {
        $rendered = $this->renderCampaign('Objet', null, 'Compatibilité', introBlocks: [
            ['id' => 'q', 'kind' => 'quote', 'text' => '<strong>Écouter</strong><script>bad()</script>', 'attribution' => 'Auteur'],
            ['id' => 'l', 'kind' => 'list', 'text' => '<p>Premier</p><p>Second</p>', 'ordered' => true],
            ['id' => 'a', 'kind' => 'article', 'text' => 'Notre introduction <a href="https://example.test/source">source</a>', 'articleId' => 12, 'articleTitle' => 'Article retiré', 'articleUrl' => 'https://example.test/articles/retire', 'showCover' => true, 'coverImage' => 'https://example.test/cover.webp'],
        ]);
        self::assertStringContainsString('<blockquote', $rendered->html);
        self::assertStringContainsString('<ol ', $rendered->html);
        self::assertStringContainsString('<li>Premier</li>', $rendered->html);
        self::assertStringContainsString("1. Premier\n2. Second", $rendered->text);
        self::assertStringContainsString('— Auteur', $rendered->text);
        self::assertStringContainsString('Notre introduction', $rendered->html);
        self::assertStringContainsString('https://example.test/source', $rendered->html);
        self::assertStringNotContainsString('https://example.test/articles/retire', $rendered->html);
        self::assertStringNotContainsString('https://example.test/articles/retire', $rendered->text);
        self::assertStringNotContainsString('cover.webp', $rendered->html);
        self::assertStringNotContainsString('bad()', $rendered->html);
    }

    /**
     * @param list<array<string, mixed>>|null $introBlocks
     * @param list<MailingRecommendation>     $recommendations
     */
    private function renderCampaign(string $emailSubject, ?string $subtitle, string $mainText, ?array $introBlocks = null, ?string $preheader = null, array $recommendations = [], ?MailingCampaignContent $structuredContent = null, ?ArticleRepositoryInterface $articleRepository = null, MailingCampaignType $campaignType = MailingCampaignType::NEWSLETTER, ?string $bannerImagePath = null): RenderedNewsletter
    {
        $twig = new Environment(new FilesystemLoader(__DIR__ . '/../../../../templates'));
        $twig->addFunction(new TwigFunction('asset', static fn (string $path): string => "/{$path}"));
        $twig->addFunction(new TwigFunction('absolute_url', static fn (string $path): string => "https://example.test{$path}"));
        $twig->addFilter(new TwigFilter('trans', static fn (string $value): string => $value));

        $urlGenerator = $this->createMock(UrlGeneratorInterface::class);
        $urlGenerator->expects($this->exactly(2))
            ->method('generate')
            ->willReturn('https://example.test/newsletter/unsubscribe/__unsubscribe_token__');

        $mailingCampaign = new MailingCampaign(
            internalTitle: 'Campagne de test',
            emailSubject: $emailSubject,
            publicTitle: 'Titre public',
            mainText: $mainText,
            templateKey: null === $structuredContent ? 'default' : $campaignType->value,
            campaignType: null === $structuredContent ? null : $campaignType,
            bannerImagePath: $bannerImagePath,
            structuredContent: $structuredContent,
            callToActionLabel: 'Contact us',
            callToActionUrl: 'https://example.test/contact',
            audienceFilter: NewsletterAudienceFilter::empty(),
            subtitle: $subtitle,
            introBlocks: $introBlocks,
            preheader: $preheader,
        );

        $mailingCampaign->replaceRecommendations($recommendations);

        return (new TwigNewsletterRenderer($twig, $urlGenerator, new NewsletterMainTextFormatter(), new NewsletterRichTextFormatter(), $articleRepository))->render($mailingCampaign);
    }
}
