<?php

declare(strict_types=1);

namespace App\Domain\Model\Mailing;

use App\Domain\Model\Behavior\UuidIdentifiableInterface;
use App\Domain\Model\Behavior\UuidIdentifiableTrait;
use DateTimeImmutable;
use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;

final class MailingCampaign implements UuidIdentifiableInterface
{
    use UuidIdentifiableTrait;

    /**
     * @param list<MailingRecommendation> $recommendations
     */
    public function __construct(
        private string $internalTitle,
        private string $emailSubject,
        private string $publicTitle,
        private string $mainText,
        private string $templateKey,
        private NewsletterAudienceFilter $audienceFilter,
        private ?string $subtitle = null,
        private ?string $callToActionLabel = null,
        private ?string $callToActionUrl = null,
        private ?string $bannerImagePath = null,
        private MailingCampaignStatus $status = MailingCampaignStatus::DRAFT,
        private array $recommendations = [],
        private DateTimeImmutable $createdAt = new DateTimeImmutable(),
        private DateTimeImmutable $updatedAt = new DateTimeImmutable(),
        private ?DateTimeImmutable $lastTestSentAt = null,
        private ?Uuid $appliedAudienceMaskUuid = null,
        private ?string $appliedAudienceMaskName = null,
        private ?string $preheader = null,
        /** @var list<array<string, mixed>>|null */
        private ?array $introBlocks = null,
        ?Uuid $uuid = null,
        private ?MailingCampaignType $campaignType = null,
        private ?MailingCampaignContent $structuredContent = null,
        private int $outreachExclusionWeeks = 0,
    ) {
        $this->initializeUuid($uuid);
        self::assertOutreachExclusionWeeks($outreachExclusionWeeks);
        if (null !== $structuredContent && null !== $campaignType) {
            $structuredContent->assertMatchesType($campaignType);
        }
        $this->assertContentIsValid($internalTitle, $emailSubject, $publicTitle, $mainText, $templateKey);
        self::assertIntroBlocksAreValid($introBlocks);
        $this->preheader = $this->normalizeNullableString($preheader);
        self::assertPreheaderIsValid($this->preheader);
        $this->subtitle = $this->normalizeNullableString($subtitle);
        $this->callToActionLabel = $this->normalizeNullableString($callToActionLabel);
        $this->callToActionUrl = $this->normalizeNullableString($callToActionUrl);
        $this->bannerImagePath = $this->normalizeNullableString($bannerImagePath);
        $this->assertCallToActionIsConsistent($this->callToActionLabel, $this->callToActionUrl);
        $this->assertRecommendationList($recommendations);
        $this->appliedAudienceMaskName = $this->normalizeNullableString($appliedAudienceMaskName);
        $this->assertAppliedAudienceMaskIsConsistent();
        $this->assertStatusIsConsistent($status, $lastTestSentAt);
        $this->assertAudienceAllowed($audienceFilter);
    }

    public function getOutreachExclusionWeeks(): int
    {
        return $this->outreachExclusionWeeks;
    }

    public function setOutreachExclusionWeeks(int $weeks): void
    {
        $this->assertEditable();
        self::assertOutreachExclusionWeeks($weeks);
        $this->outreachExclusionWeeks = $weeks;
        $this->markAsUpdated();
    }

    private static function assertOutreachExclusionWeeks(int $weeks): void
    {
        if (0 > $weeks || 520 < $weeks) {
            throw new InvalidArgumentException('Outreach exclusion must be between 0 and 520 weeks.');
        }
    }

    public function getCampaignType(): ?MailingCampaignType
    {
        return $this->campaignType;
    }

    public function setCampaignType(MailingCampaignType $campaignType): void
    {
        if ($this->campaignType === $campaignType) {
            return;
        }

        $this->assertEditable();
        if (null !== $this->structuredContent) {
            throw new InvalidArgumentException('Changing structured campaign type requires an explicit content conversion.');
        }
        if (MailingCampaignType::OUTREACH === $campaignType && $this->audienceFilter->includesFreeSubscribers()) {
            throw new InvalidArgumentException('Newsletter subscribers cannot be included as an outreach audience source.');
        }
        $this->campaignType = $campaignType;
        $this->markAsUpdated();
    }

    public function getStructuredContent(): ?MailingCampaignContent
    {
        return $this->structuredContent;
    }

    public function setStructuredContent(MailingCampaignContent $structuredContent): void
    {
        $this->assertEditable();
        if (null === $this->campaignType) {
            throw new InvalidArgumentException('Structured content requires a campaign type.');
        }
        if ($this->templateKey !== $this->campaignType->value) {
            throw new InvalidArgumentException('Legacy content must be converted explicitly before adding structured sections.');
        }
        $structuredContent->assertMatchesType($this->campaignType);
        $this->structuredContent = $structuredContent;
        $this->markAsUpdated();
    }

    /** @return list<MailingRecommendation> */
    public function getVisibleRecommendations(): array
    {
        if (null !== $this->structuredContent && !$this->structuredContent->isSectionEnabled('recommendations')) {
            return [];
        }

        return array_values(array_filter($this->recommendations, static fn (MailingRecommendation $mailingRecommendation): bool => $mailingRecommendation->isActive()));
    }

    public function assertReadyForDelivery(): void
    {
        if (null === $this->campaignType && !$this->hasDeliveryStarted()) {
            throw new InvalidArgumentException('Mailing campaign type must be selected before delivery.');
        }
        if (null === $this->structuredContent) {
            return;
        }
        if (MailingCampaignType::OUTREACH === $this->campaignType) {
            if (!$this->structuredContent->hasVisibleText('proposal')) {
                throw new InvalidArgumentException('Outreach requires a visible proposal.');
            }

            return;
        }
        foreach (MailingCampaignContent::NEWSLETTER_SECTIONS as $sectionKey) {
            if ($this->structuredContent->hasVisibleText($sectionKey)) {
                return;
            }
        }
        if ([] === $this->getVisibleRecommendations()) {
            throw new InvalidArgumentException('Mailing requires visible content.');
        }
    }

    public function getInternalTitle(): string
    {
        return $this->internalTitle;
    }

    public function getEmailSubject(): string
    {
        return $this->emailSubject;
    }

    public function getPublicTitle(): string
    {
        return $this->publicTitle;
    }

    public function getMainText(): string
    {
        if (null === $this->structuredContent) {
            return $this->mainText;
        }
        $paragraphs = [];
        $keys = MailingCampaignType::OUTREACH === $this->campaignType
            ? MailingCampaignContent::OUTREACH_SECTIONS : MailingCampaignContent::NEWSLETTER_SECTIONS;
        foreach ($keys as $key) {
            if (!$this->structuredContent->isSectionEnabled($key)) {
                continue;
            }
            foreach ($this->structuredContent->getBlocks($key) as $block) {
                $text = (string) ($block['text'] ?? '');
                $text = preg_replace('~<(script|style)\b[^>]*>.*?</\1>~is', '', $text) ?? '';
                $text = preg_replace('~<br\s*/?>|</p>~i', "\n", $text) ?? '';
                $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5);
                $text = trim(str_replace("\u{00A0}", ' ', $text));
                if ('' !== $text) {
                    $paragraphs[] = $text;
                }
            }
        }

        return implode("\n\n", $paragraphs);
    }

    public function getPreheader(): ?string
    {
        return $this->preheader;
    }

    /** @return list<array<string, mixed>>|null */
    public function getIntroBlocks(): ?array
    {
        return $this->introBlocks;
    }

    public function getSubtitle(): ?string
    {
        return $this->subtitle;
    }

    public function getCallToActionLabel(): ?string
    {
        return $this->callToActionLabel;
    }

    public function getCallToActionUrl(): ?string
    {
        return $this->callToActionUrl;
    }

    public function getBannerImagePath(): ?string
    {
        return $this->bannerImagePath;
    }

    public function getTemplateKey(): string
    {
        return $this->templateKey;
    }

    public function getAudienceFilter(): NewsletterAudienceFilter
    {
        return $this->audienceFilter;
    }

    public function getStatus(): MailingCampaignStatus
    {
        return $this->status;
    }

    /**
     * @return list<MailingRecommendation>
     */
    public function getRecommendations(): array
    {
        return $this->recommendations;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getLastTestSentAt(): ?DateTimeImmutable
    {
        return $this->lastTestSentAt;
    }

    public function getAppliedAudienceMaskUuid(): ?Uuid
    {
        return $this->appliedAudienceMaskUuid;
    }

    public function getAppliedAudienceMaskName(): ?string
    {
        return $this->appliedAudienceMaskName;
    }

    /** @param list<array<string, mixed>>|null $introBlocks */
    public function updateContent(
        string $internalTitle,
        string $emailSubject,
        string $publicTitle,
        string $mainText,
        string $templateKey,
        ?string $subtitle,
        ?string $callToActionLabel,
        ?string $callToActionUrl,
        ?string $bannerImagePath,
        ?string $preheader = null,
        ?array $introBlocks = null,
    ): void {
        $this->assertEditable();
        $this->assertContentIsValid($internalTitle, $emailSubject, $publicTitle, $mainText, $templateKey);
        self::assertIntroBlocksAreValid($introBlocks);
        $preheader = $this->normalizeNullableString($preheader);
        self::assertPreheaderIsValid($preheader);
        $subtitle = $this->normalizeNullableString($subtitle);
        $callToActionLabel = $this->normalizeNullableString($callToActionLabel);
        $callToActionUrl = $this->normalizeNullableString($callToActionUrl);
        $bannerImagePath = $this->normalizeNullableString($bannerImagePath);
        $this->assertCallToActionIsConsistent($callToActionLabel, $callToActionUrl);

        $this->internalTitle = $internalTitle;
        $this->emailSubject = $emailSubject;
        $this->publicTitle = $publicTitle;
        $this->mainText = $mainText;
        $this->preheader = $preheader;
        $this->introBlocks = $introBlocks;
        $this->subtitle = $subtitle;
        $this->callToActionLabel = $callToActionLabel;
        $this->callToActionUrl = $callToActionUrl;
        $this->bannerImagePath = $bannerImagePath;
        $this->templateKey = $templateKey;
        $this->markAsUpdated();
    }

    /** @param list<array<string, mixed>>|null $introBlocks */
    private static function assertIntroBlocksAreValid(?array $introBlocks): void
    {
        if (null === $introBlocks) {
            return;
        }

        $hasParagraph = false;
        $seenIds = [];

        foreach ($introBlocks as $introBlock) {
            $kind = $introBlock['kind'] ?? null;
            $id = $introBlock['id'] ?? null;
            $text = $introBlock['text'] ?? null;
            $imagePath = $introBlock['imagePath'] ?? null;

            if (!is_string($id) || 1 !== preg_match('/^[a-zA-Z0-9-]{1,64}$/', $id) || isset($seenIds[$id])
                || !in_array($kind, ['paragraph', 'image', 'split', 'quote', 'list', 'article'], true)) {
                throw new InvalidArgumentException('Invalid mailing introduction block.');
            }

            MailingEditorialBlock::validate($introBlock);
            $seenIds[$id] = true;

            if (in_array($kind, ['paragraph', 'split', 'quote', 'list', 'article'], true)) {
                if (!is_string($text) || '' === trim(strip_tags($text))) {
                    throw new InvalidArgumentException('Mailing introduction block requires text.');
                }

                $hasParagraph = true;
            }

            if (in_array($kind, ['image', 'split'], true)
                && (!is_string($imagePath) || 1 !== preg_match('~^uploads/mailing/content/[a-z0-9._-]+$~i', $imagePath))) {
                throw new InvalidArgumentException('Invalid mailing introduction image path.');
            }

            if (in_array($kind, ['image', 'split'], true)
                && true !== ($introBlock['imageDecorative'] ?? false)
                && (false === is_string($introBlock['imageAlt'] ?? null) || '' === trim($introBlock['imageAlt']))) {
                throw new InvalidArgumentException('Mailing introduction image needs alternative text.');
            }

            if ('split' === $kind && !in_array($introBlock['imageSide'] ?? null, ['left', 'right'], true)) {
                throw new InvalidArgumentException('Invalid mailing introduction image position.');
            }
        }

        if (!$hasParagraph) {
            throw new InvalidArgumentException('Mailing introduction requires a paragraph.');
        }
    }

    private static function assertPreheaderIsValid(?string $preheader): void
    {
        if (null !== $preheader && 255 < mb_strlen($preheader)) {
            throw new InvalidArgumentException('Mailing preheader is too long.');
        }
    }

    /**
     * @param list<MailingRecommendation> $recommendations
     */
    public function replaceRecommendations(array $recommendations): void
    {
        $this->assertEditable();
        $this->assertRecommendationList($recommendations);
        $this->recommendations = $recommendations;
        $this->markAsUpdated();
    }

    public function assertAudienceAllowed(NewsletterAudienceFilter $audienceFilter): void
    {
        if (MailingCampaignType::OUTREACH === $this->campaignType && $audienceFilter->includesFreeSubscribers()) {
            throw new InvalidArgumentException('Newsletter subscribers cannot be included as an outreach audience source.');
        }
    }

    public function updateAudienceFilter(NewsletterAudienceFilter $audienceFilter): void
    {
        $this->assertEditable();
        $this->assertAudienceAllowed($audienceFilter);
        $this->audienceFilter = MailingCampaignType::NEWSLETTER === $this->campaignType ? $audienceFilter->withFreeSubscribers(true) : $audienceFilter;
        $this->appliedAudienceMaskUuid = null;
        $this->appliedAudienceMaskName = null;
        $this->markAsUpdated();
    }

    public function applyAudienceMask(MailingAudienceMask $mailingAudienceMask): void
    {
        $this->assertEditable();
        $this->assertAudienceAllowed($mailingAudienceMask->getAudienceFilter());
        $this->audienceFilter = MailingCampaignType::NEWSLETTER === $this->campaignType ? $mailingAudienceMask->getAudienceFilter()->withFreeSubscribers(true) : $mailingAudienceMask->getAudienceFilter();
        $this->appliedAudienceMaskUuid = $mailingAudienceMask->getUuid();
        $this->appliedAudienceMaskName = $mailingAudienceMask->getName();
        $this->markAsUpdated();
    }

    public function markReadyForTest(): void
    {
        $this->status = MailingCampaignStatus::READY_FOR_TEST;
        $this->markAsUpdated();
    }

    public function markTestSent(?DateTimeImmutable $sentAt = null): void
    {
        $this->lastTestSentAt = $sentAt ?? new DateTimeImmutable();
        $this->markAsUpdated($this->lastTestSentAt);
    }

    public function markDeliveryQueued(): void
    {
        $this->status = MailingCampaignStatus::DELIVERY_QUEUED;
        $this->markAsUpdated();
    }

    public function markDeliverySending(): void
    {
        $this->status = MailingCampaignStatus::DELIVERY_SENDING;
        $this->markAsUpdated();
    }

    public function markDeliveryStopped(): void
    {
        $this->status = MailingCampaignStatus::DELIVERY_STOPPED;
        $this->markAsUpdated();
    }

    public function markDeliverySent(): void
    {
        $this->status = MailingCampaignStatus::DELIVERY_SENT;
        $this->markAsUpdated();
    }

    public function markDeliveryFailed(): void
    {
        $this->status = MailingCampaignStatus::DELIVERY_FAILED;
        $this->markAsUpdated();
    }

    public function hasDeliveryStarted(): bool
    {
        return in_array($this->status, [
            MailingCampaignStatus::DELIVERY_QUEUED,
            MailingCampaignStatus::DELIVERY_SENDING,
            MailingCampaignStatus::DELIVERY_STOPPED,
            MailingCampaignStatus::DELIVERY_SENT,
            MailingCampaignStatus::DELIVERY_FAILED,
        ], true);
    }

    public function isEditable(): bool
    {
        return !$this->hasDeliveryStarted();
    }

    public function canStopDelivery(): bool
    {
        return in_array($this->status, [
            MailingCampaignStatus::DELIVERY_QUEUED,
            MailingCampaignStatus::DELIVERY_SENDING,
            MailingCampaignStatus::DELIVERY_FAILED,
        ], true);
    }

    public function canBeDeleted(): bool
    {
        if (MailingCampaignType::OUTREACH === $this->campaignType && $this->hasDeliveryStarted()) {
            return false;
        }

        return !in_array($this->status, [
            MailingCampaignStatus::DELIVERY_QUEUED,
            MailingCampaignStatus::DELIVERY_SENDING,
        ], true);
    }

    public function canExtendAudience(): bool
    {
        return in_array($this->status, [
            MailingCampaignStatus::DELIVERY_SENT,
            MailingCampaignStatus::DELIVERY_STOPPED,
            MailingCampaignStatus::DELIVERY_FAILED,
        ], true);
    }

    private function assertContentIsValid(
        string $internalTitle,
        string $emailSubject,
        string $publicTitle,
        string $mainText,
        string $templateKey,
    ): void {
        $this->assertNotBlank($internalTitle, 'Mailing campaign internal title cannot be blank.');
        $this->assertNotBlank($emailSubject, 'Mailing campaign email subject cannot be blank.');
        $this->assertNotBlank($publicTitle, 'Mailing campaign public title cannot be blank.');
        if (null === $this->structuredContent) {
            $this->assertNotBlank($mainText, 'Mailing campaign main text cannot be blank.');
        }
        $this->assertNotBlank($templateKey, 'Mailing campaign template key cannot be blank.');
        if (null === $this->structuredContent && 'default' !== $templateKey) {
            throw new InvalidArgumentException('Legacy content requires the default mailing template.');
        }
        if (null !== $this->structuredContent && $templateKey !== $this->campaignType?->value) {
            throw new InvalidArgumentException('Structured content requires its campaign template.');
        }
    }

    /**
     * @param list<mixed> $recommendations
     */
    private function assertRecommendationList(array $recommendations): void
    {
        $positions = [];

        foreach ($recommendations as $recommendation) {
            if (!$recommendation instanceof MailingRecommendation) {
                throw new InvalidArgumentException('Mailing campaign recommendations must contain MailingRecommendation values only.');
            }

            $position = $recommendation->getPosition();

            if (isset($positions[$position])) {
                throw new InvalidArgumentException('Mailing campaign recommendation positions must be unique.');
            }

            $positions[$position] = true;
        }
    }

    private function assertEditable(): void
    {
        if ($this->isEditable()) {
            return;
        }

        throw new InvalidArgumentException('Mailing campaign can no longer be edited.');
    }

    private function assertStatusIsConsistent(MailingCampaignStatus $status, ?DateTimeImmutable $lastTestSentAt): void
    {
        if (MailingCampaignStatus::TEST_SENT === $status && !$lastTestSentAt instanceof DateTimeImmutable) {
            throw new InvalidArgumentException('Mailing campaign test sent status requires a last test sent date.');
        }
    }

    private function assertNotBlank(string $value, string $message): void
    {
        if ('' === trim($value)) {
            throw new InvalidArgumentException($message);
        }
    }

    private function assertCallToActionIsConsistent(?string $callToActionLabel, ?string $callToActionUrl): void
    {
        if ((null === $callToActionLabel) !== (null === $callToActionUrl)) {
            throw new InvalidArgumentException('Mailing campaign call to action label and URL must either both be filled or both be empty.');
        }
    }

    private function assertAppliedAudienceMaskIsConsistent(): void
    {
        if ((null === $this->appliedAudienceMaskUuid) !== (null === $this->appliedAudienceMaskName)) {
            throw new InvalidArgumentException('Mailing campaign applied audience mask metadata must be fully defined or fully empty.');
        }
    }

    private function normalizeNullableString(?string $value): ?string
    {
        if (null === $value) {
            return null;
        }

        $value = trim($value);

        return '' === $value ? null : $value;
    }

    private function markAsUpdated(?DateTimeImmutable $updatedAt = null): void
    {
        $this->updatedAt = $updatedAt ?? new DateTimeImmutable();
    }
}
