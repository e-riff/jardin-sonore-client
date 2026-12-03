<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Mcp;

use App\Application\Mailing\MailingArticleBlockResolver;
use App\Application\Mcp\MailingDraftManager;
use App\Application\Mcp\McpImagePayload;
use App\Application\Storage\MailingIntroImageStorageInterface;
use App\Domain\Model\Editorial\Article;
use App\Domain\Model\Mailing\MailingAudienceMask;
use App\Domain\Model\Mailing\MailingCampaign;
use App\Domain\Model\Mailing\MailingRecommendation;
use App\Domain\Model\Mailing\NewsletterAudienceFilter;
use App\Domain\Repository\ArticleRepositoryInterface;
use App\Domain\Repository\MailingAudienceMaskRepositoryInterface;
use App\Domain\Repository\MailingCampaignRepositoryInterface;
use App\Infrastructure\Mailing\NewsletterRichTextFormatter;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Validation;

final class MailingDraftManagerTest extends TestCase
{
    public function testOutreachDelayIsReadableEditableAndPreservedOnPartialUpdate(): void
    {
        $campaign = null;
        $repository = $this->createStub(MailingCampaignRepositoryInterface::class);
        $repository->method('findByUuid')->willReturnCallback(static function () use (&$campaign): ?MailingCampaign { return $campaign; });
        $repository->method('save')->willReturnCallback(static function (MailingCampaign $savedCampaign) use (&$campaign): void { $campaign = $savedCampaign; });
        $manager = new MailingDraftManager($repository, $this->createStub(MailingAudienceMaskRepositoryInterface::class), new NewsletterRichTextFormatter(), 8);
        $created = $manager->create(['requestId' => 'outreach-window', 'campaignType' => 'outreach', 'internalTitle' => 'Internal', 'emailSubject' => 'Subject', 'publicTitle' => 'Title', 'mainText' => 'Proposal']);
        self::assertSame(8, $created['outreachExclusionWeeks']);
        $updated = $manager->update($created['campaignUuid'], ['revision' => $created['revision'], 'outreachExclusionWeeks' => 3]);
        self::assertSame(3, $updated['outreachExclusionWeeks']);
        self::assertNotSame($created['revision'], $updated['revision']);
        $partial = $manager->update($created['campaignUuid'], ['revision' => $updated['revision'], 'emailSubject' => 'Updated']);
        self::assertSame(3, $partial['outreachExclusionWeeks']);
    }

    public function testTypedDraftKeepsStructuredContentOnPartialUpdate(): void
    {
        $campaign = null;
        $repository = $this->createStub(MailingCampaignRepositoryInterface::class);
        $repository->method('findByUuid')->willReturnCallback(static function () use (&$campaign): ?MailingCampaign { return $campaign; });
        $repository->method('save')->willReturnCallback(static function (MailingCampaign $savedCampaign) use (&$campaign): void { $campaign = $savedCampaign; });
        $maskRepository = $this->createStub(MailingAudienceMaskRepositoryInterface::class);
        $maskRepository->method('findNewsletterMask')->willReturn(new MailingAudienceMask('Newsletter', new NewsletterAudienceFilter(departmentCodes: ['42'])));
        $manager = new MailingDraftManager($repository, $maskRepository, new NewsletterRichTextFormatter());
        $created = $manager->create([
            'requestId' => 'typed-draft', 'campaignType' => 'newsletter', 'internalTitle' => 'Internal', 'emailSubject' => 'Subject', 'publicTitle' => 'Title',
            'structuredContent' => ['version' => 1, 'sections' => ['editorial' => ['enabled' => true, 'blocks' => [['id' => 'e', 'kind' => 'paragraph', 'text' => 'Hello']]]]],
        ]);
        $updated = $manager->update($created['campaignUuid'], ['revision' => $created['revision'], 'emailSubject' => 'Updated']);
        self::assertSame('newsletter', $updated['campaignType']);
        self::assertSame($created['structuredContent'], $updated['structuredContent']);
        self::assertNotSame($created['revision'], $updated['revision']);
    }

    public function testSentCampaignCanBeReadButCannotBeEdited(): void
    {
        $campaign = $this->campaign();
        $campaign->markDeliveryQueued();
        $repository = $this->createMock(MailingCampaignRepositoryInterface::class);
        $repository->method('findByUuid')->willReturn($campaign);
        $repository->expects(self::never())->method('save');
        $manager = new MailingDraftManager($repository, $this->createStub(MailingAudienceMaskRepositoryInterface::class), new NewsletterRichTextFormatter());

        self::assertFalse($manager->get((string) $campaign->getUuid())['editable']);
        self::assertSame('delivery_queued', $manager->get((string) $campaign->getUuid())['status']);
        $this->expectException(InvalidArgumentException::class);
        $manager->update((string) $campaign->getUuid(), ['revision' => $manager->get((string) $campaign->getUuid())['revision'], 'emailSubject' => 'Nouveau sujet']);
    }

    public function testCreateAndUpdateTextKeepsExistingImageBlocks(): void
    {
        $campaign = $this->campaign();
        $campaign->updateContent(
            'Interne', 'Sujet', 'Titre', 'Texte', 'default', null, null, null, null,
            introBlocks: [
                ['id' => 'p1', 'kind' => 'paragraph', 'text' => 'Avant'],
                ['id' => 'i1', 'kind' => 'image', 'imagePath' => 'uploads/mailing/content/photo.jpg', 'imageAlt' => 'Photo', 'imageDecorative' => false],
            ],
        );
        $repository = $this->createMock(MailingCampaignRepositoryInterface::class);
        $repository->method('findByUuid')->willReturn($campaign);
        $repository->expects(self::once())->method('save');
        $manager = new MailingDraftManager($repository, $this->createStub(MailingAudienceMaskRepositoryInterface::class), new NewsletterRichTextFormatter());

        $result = $manager->update((string) $campaign->getUuid(), [
            'revision' => $manager->get((string) $campaign->getUuid())['revision'],
            'introBlocks' => [
                ['id' => 'p1', 'kind' => 'paragraph', 'text' => '<strong>Après</strong>'],
                ['id' => 'i1', 'kind' => 'image'],
            ],
        ]);

        self::assertSame('uploads/mailing/content/photo.jpg', $campaign->getIntroBlocks()[1]['imagePath']);
        self::assertSame('<strong>Après</strong>', $campaign->getIntroBlocks()[0]['text']);
        self::assertSame('Après', $result['mainText']);
    }

    public function testKeepsAnExistingLongRecommendationWhenUnchanged(): void
    {
        $campaign = $this->campaign();
        $recommendation = new MailingRecommendation('Conseil', null, str_repeat('a', 450), 1);
        $campaign->replaceRecommendations([$recommendation]);
        $repository = $this->createMock(MailingCampaignRepositoryInterface::class);
        $repository->method('findByUuid')->willReturn($campaign);
        $repository->expects(self::once())->method('save');
        $manager = new MailingDraftManager($repository, $this->createStub(MailingAudienceMaskRepositoryInterface::class), new NewsletterRichTextFormatter());
        $view = $manager->get((string) $campaign->getUuid());
        $manager->update((string) $campaign->getUuid(), ['revision' => $view['revision'], 'recommendations' => [['recommendationUuid' => (string) $recommendation->getUuid(), 'title' => 'Conseil', 'text' => str_repeat('a', 450)]]]);
        self::assertSame(str_repeat('a', 450), $campaign->getRecommendations()[0]->getText());
    }

    public function testRejectsAChangedRecommendationLongerThan420VisibleCharacters(): void
    {
        $campaign = $this->campaign();
        $recommendation = new MailingRecommendation('Conseil', null, str_repeat('a', 450), 1);
        $campaign->replaceRecommendations([$recommendation]);
        $repository = $this->createMock(MailingCampaignRepositoryInterface::class);
        $repository->method('findByUuid')->willReturn($campaign);
        $repository->expects(self::never())->method('save');
        $manager = new MailingDraftManager($repository, $this->createStub(MailingAudienceMaskRepositoryInterface::class), new NewsletterRichTextFormatter());
        $this->expectException(InvalidArgumentException::class);
        $manager->update((string) $campaign->getUuid(), ['revision' => $manager->get((string) $campaign->getUuid())['revision'], 'recommendations' => [['recommendationUuid' => (string) $recommendation->getUuid(), 'title' => 'Conseil', 'text' => str_repeat('b', 421)]]]);
    }

    public function testRecommendationLinkUrlDoesNotConsumeVisibleCharacterLimit(): void
    {
        $campaign = $this->campaign();
        $recommendation = new MailingRecommendation('Conseil', null, 'Texte initial', 1);
        $campaign->replaceRecommendations([$recommendation]);
        $repository = $this->createStub(MailingCampaignRepositoryInterface::class);
        $repository->method('findByUuid')->willReturn($campaign);
        $manager = new MailingDraftManager($repository, $this->createStub(MailingAudienceMaskRepositoryInterface::class), new NewsletterRichTextFormatter());
        $linkedText = '<a href="https://example.test/une-adresse-longue">' . str_repeat('é', 420) . '</a>';
        $manager->update((string) $campaign->getUuid(), ['revision' => $manager->get((string) $campaign->getUuid())['revision'], 'recommendations' => [['recommendationUuid' => (string) $recommendation->getUuid(), 'title' => 'Conseil', 'text' => $linkedText]]]);
        self::assertSame($linkedText, $campaign->getRecommendations()[0]->getText());
    }

    public function testRejectsRecommendationWithoutVisibleText(): void
    {
        $campaign = $this->campaign();
        $recommendation = new MailingRecommendation('Conseil', null, 'Texte initial', 1);
        $campaign->replaceRecommendations([$recommendation]);
        $repository = $this->createStub(MailingCampaignRepositoryInterface::class);
        $repository->method('findByUuid')->willReturn($campaign);
        $manager = new MailingDraftManager($repository, $this->createStub(MailingAudienceMaskRepositoryInterface::class), new NewsletterRichTextFormatter());
        $this->expectException(InvalidArgumentException::class);
        $manager->update((string) $campaign->getUuid(), ['revision' => $manager->get((string) $campaign->getUuid())['revision'], 'recommendations' => [['recommendationUuid' => (string) $recommendation->getUuid(), 'title' => 'Conseil', 'text' => '<a href="https://example.test"> </a>']]]);
    }

    public function testStaleRevisionCannotOverwriteChanges(): void
    {
        $campaign = $this->campaign();
        $repository = $this->createMock(MailingCampaignRepositoryInterface::class);
        $repository->method('findByUuid')->willReturn($campaign);
        $repository->expects(self::never())->method('save');
        $manager = new MailingDraftManager($repository, $this->createStub(MailingAudienceMaskRepositoryInterface::class), new NewsletterRichTextFormatter());

        $this->expectException(InvalidArgumentException::class);
        $manager->update((string) $campaign->getUuid(), ['revision' => str_repeat('0', 64), 'emailSubject' => 'Autre']);
    }

    public function testEditorialBlocksAreSanitizedAndPartialSectionsPreserved(): void
    {
        $campaign = null;
        $repository = $this->createStub(MailingCampaignRepositoryInterface::class);
        $repository->method('findByUuid')->willReturnCallback(static function () use (&$campaign): ?MailingCampaign { return $campaign; });
        $repository->method('save')->willReturnCallback(static function (MailingCampaign $savedCampaign) use (&$campaign): void { $campaign = $savedCampaign; });
        $manager = new MailingDraftManager($repository, $this->createStub(MailingAudienceMaskRepositoryInterface::class), new NewsletterRichTextFormatter());
        $created = $manager->create([
            'requestId' => 'editorial-blocks', 'campaignType' => 'outreach', 'internalTitle' => 'Internal', 'emailSubject' => 'Subject', 'publicTitle' => 'Title',
            'structuredContent' => ['version' => 1, 'sections' => [
                'proposal' => ['enabled' => true, 'blocks' => [['id' => 'q', 'kind' => 'quote', 'text' => '<strong>Quote</strong><script>alert(1)</script>', 'attribution' => 'Author']]],
                'approach' => ['enabled' => true, 'blocks' => [['id' => 'l', 'kind' => 'list', 'text' => '<ul><li>One</li><li>Two</li></ul>', 'ordered' => false]]],
            ]],
        ]);
        self::assertStringNotContainsString('script', $created['structuredContent']['sections']['proposal']['blocks'][0]['text']);
        $updated = $manager->update($created['campaignUuid'], ['revision' => $created['revision'], 'structuredContent' => ['version' => 1, 'sections' => ['proposal' => ['enabled' => false, 'blocks' => [['id' => 'q', 'kind' => 'quote', 'attribution' => 'Updated']]]]]]);
        self::assertSame($created['structuredContent']['sections']['approach'], $updated['structuredContent']['sections']['approach']);
        self::assertSame('Updated', $updated['structuredContent']['sections']['proposal']['blocks'][0]['attribution']);
        self::assertSame($created['structuredContent']['sections']['proposal']['blocks'][0]['text'], $updated['structuredContent']['sections']['proposal']['blocks'][0]['text']);
    }

    public function testImageUploadCreatesBlockAndFailedCreationCleansUpload(): void
    {
        $repository = $this->createMock(MailingCampaignRepositoryInterface::class);
        $repository->expects(self::never())->method('save');
        $storage = $this->createMock(MailingIntroImageStorageInterface::class);
        $storage->expects(self::once())->method('store')->willReturn('uploads/mailing/content/new.png');
        $storage->expects(self::once())->method('delete')->with('uploads/mailing/content/new.png');
        $imagePayload = new McpImagePayload(Validation::createValidator());
        $manager = new MailingDraftManager($repository, $this->createStub(MailingAudienceMaskRepositoryInterface::class), new NewsletterRichTextFormatter(), mcpImagePayload: $imagePayload, mailingIntroImageStorage: $storage);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('alternative text');
        $manager->create([
            'requestId' => 'uploaded-image', 'campaignType' => 'outreach', 'internalTitle' => 'Internal', 'emailSubject' => 'Subject', 'publicTitle' => 'Title',
            'introBlocks' => [['id' => 'i', 'kind' => 'image', 'imageBase64' => 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a0u8AAAAASUVORK5CYII=', 'filename' => 'image.png']],
        ]);
    }

    public function testCreatesUploadedImageAndPublishedArticleBlocks(): void
    {
        $article = new Article(12, 'Article', 'article', 'Summary', 'article', 'Author', [], [], 'https://example.test/cover.jpg', 'Cover', null, null, true, new DateTimeImmutable(), new DateTimeImmutable());
        $articleRepository = $this->createStub(ArticleRepositoryInterface::class);
        $articleRepository->method('getById')->willReturn($article);
        $storage = $this->createMock(MailingIntroImageStorageInterface::class);
        $storage->expects(self::once())->method('store')->willReturn('uploads/mailing/content/new.png');
        $storage->expects(self::never())->method('delete');
        $manager = new MailingDraftManager(
            $this->createStub(MailingCampaignRepositoryInterface::class), $this->createStub(MailingAudienceMaskRepositoryInterface::class), new NewsletterRichTextFormatter(),
            mailingArticleBlockResolver: new MailingArticleBlockResolver($articleRepository, 'https://example.test'),
            mcpImagePayload: new McpImagePayload(Validation::createValidator()), mailingIntroImageStorage: $storage,
        );
        $result = $manager->create([
            'requestId' => 'full-blocks', 'campaignType' => 'outreach', 'internalTitle' => 'Internal', 'emailSubject' => 'Subject', 'publicTitle' => 'Title',
            'structuredContent' => ['version' => 1, 'sections' => ['proposal' => ['enabled' => true, 'blocks' => [
                ['id' => 'i', 'kind' => 'image', 'imageBase64' => 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a0u8AAAAASUVORK5CYII=', 'filename' => 'image.png', 'imageAlt' => 'Photo'],
                ['id' => 'a', 'kind' => 'article', 'articleId' => 12, 'showCover' => true, 'text' => '<strong>Read</strong>'],
            ]]]],
        ]);
        $blocks = $result['structuredContent']['sections']['proposal']['blocks'];
        self::assertSame('uploads/mailing/content/new.png', $blocks[0]['imagePath']);
        self::assertArrayNotHasKey('imageBase64', $blocks[0]);
        self::assertSame('https://example.test/articles/article', $blocks[1]['articleUrl']);
        self::assertSame('https://example.test/cover.jpg', $blocks[1]['coverImage']);
    }

    public function testRejectsUnexpectedSectionProperties(): void
    {
        $manager = new MailingDraftManager($this->createStub(MailingCampaignRepositoryInterface::class), $this->createStub(MailingAudienceMaskRepositoryInterface::class), new NewsletterRichTextFormatter());
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unexpected argument');
        $manager->create(['requestId' => 'unexpected-section', 'campaignType' => 'outreach', 'internalTitle' => 'Internal', 'emailSubject' => 'Subject', 'publicTitle' => 'Title', 'structuredContent' => ['version' => 1, 'sections' => ['proposal' => ['enabled' => true, 'blocks' => [], 'send' => true]]]]);
    }

    private function campaign(): MailingCampaign
    {
        return new MailingCampaign('Interne', 'Sujet', 'Titre', 'Texte', 'default', NewsletterAudienceFilter::empty(), uuid: Uuid::v4());
    }
}
