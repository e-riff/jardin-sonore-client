<?php

declare(strict_types=1);

namespace App\Application\Mailing;

use App\Application\Storage\RecommendationImageStorageInterface;
use App\Domain\Repository\MailingCampaignRepositoryInterface;
use App\Domain\Repository\NewsletterRecommendationRepositoryInterface;
use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;
use Throwable;

final readonly class UpdateNewsletterRecommendation
{
    public function __construct(
        private NewsletterRecommendationRepositoryInterface $newsletterRecommendationRepository,
        private MailingCampaignRepositoryInterface $mailingCampaignRepository,
        private NewsletterRecommendationUpdateTransactionInterface $newsletterRecommendationUpdateTransaction,
        private RecommendationImageStorageInterface $recommendationImageStorage,
    ) {
    }

    public function __invoke(
        Uuid $recommendationUuid,
        CreateNewsletterRecommendationInput $input,
    ): void {
        $recommendation = $this->newsletterRecommendationRepository->findByUuid($recommendationUuid);

        if (null === $recommendation) {
            throw new InvalidArgumentException('Newsletter recommendation not found.');
        }

        $previousImagePath = $recommendation->getImagePath();
        $imagePath = null === $input->imageFile
            ? $recommendation->getImagePath()
            : $this->recommendationImageStorage->store($input->imageFile);

        try {
            $recommendation->updateContent(
                title: $input->title,
                tag: $input->tag,
                text: $input->text,
                url: $input->url,
                linkLabel: $input->linkLabel,
                imagePath: $imagePath,
            );

            if ($input->active) {
                $recommendation->activate();
            } else {
                $recommendation->deactivate();
            }

            $this->newsletterRecommendationUpdateTransaction->run(function () use ($recommendation, $recommendationUuid, $imagePath, $previousImagePath): void {
                $this->newsletterRecommendationRepository->save($recommendation);

                if ($previousImagePath !== $imagePath) {
                    $this->mailingCampaignRepository->synchronizeRecommendationImagePath($recommendationUuid, $imagePath);
                }
            });
        } catch (Throwable $exception) {
            if (null !== $input->imageFile && null !== $imagePath) {
                $this->recommendationImageStorage->delete($imagePath);
            }
            throw $exception;
        }
    }
}
