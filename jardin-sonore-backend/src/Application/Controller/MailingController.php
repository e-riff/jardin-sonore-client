<?php

declare(strict_types=1);

namespace App\Application\Controller;

use App\Application\Backoffice\TableSort;
use App\Application\Form\CreateMailingCampaignType;
use App\Application\Form\EditMailingCampaignType;
use App\Application\Form\MailingAudienceMaskType;
use App\Application\Form\MailingTestType;
use App\Application\Form\Model\CreateMailingCampaignFormModel;
use App\Application\Form\Model\EditMailingCampaignFormModel;
use App\Application\Form\Model\MailingAudienceMaskFormModel;
use App\Application\Form\Model\MailingIntroBlockFormModel;
use App\Application\Form\Model\MailingSectionFormModel;
use App\Application\Form\Model\MailingTestFormModel;
use App\Application\Form\Model\OutreachSettingsFormModel;
use App\Application\Form\OutreachSettingsType;
use App\Application\Mailing\CreateMailingCampaign;
use App\Application\Mailing\CreateMailingCampaignInput;
use App\Application\Mailing\DeleteMailingCampaign;
use App\Application\Mailing\GetMailingAudienceMask;
use App\Application\Mailing\GetMailingCampaign;
use App\Application\Mailing\ListMailingAudienceMasks;
use App\Application\Mailing\ListMailingCampaigns;
use App\Application\Mailing\MailingCampaignSummary;
use App\Application\Mailing\MailingIntroBlockInput;
use App\Application\Mailing\NewsletterAudienceMapQueryInterface;
use App\Application\Mailing\NewsletterAudienceMunicipalityMaterializerInterface;
use App\Application\Mailing\NewsletterAudienceOptionsQueryInterface;
use App\Application\Mailing\NewsletterAudienceResolution;
use App\Application\Mailing\NewsletterAudienceResolverInterface;
use App\Application\Mailing\NewsletterRendererInterface;
use App\Application\Mailing\OutreachAudiencePolicy;
use App\Application\Mailing\SendMailingCampaign;
use App\Application\Mailing\SendMailingCampaignTest;
use App\Application\Mailing\StopMailingCampaignDelivery;
use App\Application\Mailing\UpdateMailingCampaign;
use App\Application\Mailing\UpdateMailingCampaignInput;
use App\Domain\Model\Mailing\MailingCampaignStatus;
use App\Domain\Model\Mailing\MailingCampaignType;
use App\Domain\Model\Mailing\NewsletterAudienceFilter;
use App\Domain\Model\Mailing\NewsletterAudienceRadiusOrigin;
use App\Domain\Repository\MailingAudienceMaskRepositoryInterface;
use App\Domain\Repository\MailingCampaignRepositoryInterface;
use App\Infrastructure\Mailing\MailingDeliveryOverviewReader;
use DateTimeImmutable;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

#[Route('/mailing', name: 'mailing_')]
final class MailingController extends AbstractController
{
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(Request $request, ListMailingCampaigns $listMailingCampaigns, MailingDeliveryOverviewReader $deliveryOverviewReader): Response
    {
        $query = trim(mb_substr($request->query->getString('query'), 0, 120));
        $statusFilter = $request->query->getString('status');
        $typeFilter = $request->query->getString('type');
        if (!in_array($typeFilter, ['', MailingCampaignType::NEWSLETTER->value, MailingCampaignType::OUTREACH->value, 'legacy'], true)) {
            $typeFilter = '';
        }
        $tableSort = TableSort::fromQuery(
            $request->query->getString('sort'),
            $request->query->getString('direction'),
            ['internalTitle', 'emailSubject', 'status', 'updatedAt'],
            'updatedAt',
            'desc',
        );
        $campaigns = $listMailingCampaigns();
        $campaigns = array_values(array_filter($campaigns, static function (MailingCampaignSummary $campaignSummary) use ($query, $statusFilter, $typeFilter): bool {
            $matchesQuery = '' === $query
                || false !== mb_stripos($campaignSummary->internalTitle, $query)
                || false !== mb_stripos($campaignSummary->emailSubject, $query);

            return $matchesQuery
                && ('' === $statusFilter || $campaignSummary->status->value === $statusFilter)
                && ('' === $typeFilter || ($campaignSummary->campaignType ? $campaignSummary->campaignType->value : 'legacy') === $typeFilter);
        }));
        usort($campaigns, static function ($left, $right) use ($tableSort): int {
            $leftValue = match ($tableSort->column) {
                'emailSubject' => $left->emailSubject,
                'status' => $left->status->value,
                'updatedAt' => $left->updatedAt->getTimestamp(),
                default => $left->internalTitle,
            };
            $rightValue = match ($tableSort->column) {
                'emailSubject' => $right->emailSubject,
                'status' => $right->status->value,
                'updatedAt' => $right->updatedAt->getTimestamp(),
                default => $right->internalTitle,
            };

            return $tableSort->compare($leftValue, $rightValue);
        });

        return $this->render('mailing/index.html.twig', [
            'campaigns' => $campaigns,
            'progressByCampaign' => $deliveryOverviewReader->forCampaigns(array_map(static fn (MailingCampaignSummary $summary): string => $summary->uuid->toRfc4122(), $campaigns)),
            'tableSort' => $tableSort,
            'query' => $query,
            'statusFilter' => $statusFilter,
            'typeFilter' => $typeFilter,
            'statuses' => MailingCampaignStatus::cases(),
            'campaignTypes' => MailingCampaignType::cases(),
        ]);
    }

    #[Route('/audience/municipalities/autocomplete', name: 'audience_municipalities_autocomplete', methods: ['GET'])]
    public function autocompleteMunicipalities(
        Request $request,
        NewsletterAudienceOptionsQueryInterface $newsletterAudienceOptionsQuery,
    ): JsonResponse {
        $page = max(1, $request->query->getInt('page', 1));
        $limit = 50;
        $autocompleteChoices = $newsletterAudienceOptionsQuery->searchMunicipalityAutocompleteChoices(
            query: $request->query->getString('query'),
            page: $page,
            limit: $limit,
        );

        return $this->json([
            'results' => [
                'options' => $autocompleteChoices['results'],
                'optgroups' => $autocompleteChoices['optgroups'],
            ],
            'next_page' => $autocompleteChoices['has_next_page']
                ? $this->generateUrl('mailing_audience_municipalities_autocomplete', [
                    'query' => $request->query->getString('query'),
                    'page' => $page + 1,
                ])
                : null,
        ]);
    }

    #[Route('/audience/organizations/autocomplete', name: 'audience_organizations_autocomplete', methods: ['GET'])]
    public function autocompleteOrganizations(
        Request $request,
        NewsletterAudienceOptionsQueryInterface $newsletterAudienceOptionsQuery,
    ): JsonResponse {
        $page = max(1, $request->query->getInt('page', 1));
        $limit = 50;
        $autocompleteChoices = $newsletterAudienceOptionsQuery->searchOrganizationAutocompleteChoices(
            query: $request->query->getString('query'),
            page: $page,
            limit: $limit,
        );

        return $this->json([
            'results' => [
                'options' => $autocompleteChoices['results'],
                'optgroups' => $autocompleteChoices['optgroups'],
            ],
            'next_page' => $autocompleteChoices['has_next_page']
                ? $this->generateUrl('mailing_audience_organizations_autocomplete', [
                    'query' => $request->query->getString('query'),
                    'page' => $page + 1,
                ])
                : null,
        ]);
    }

    #[Route('/audience/municipalities/in-polygon', name: 'audience_municipalities_in_polygon', methods: ['POST'])]
    public function municipalitiesInPolygon(
        Request $request,
        NewsletterAudienceMapQueryInterface $newsletterAudienceMapQuery,
    ): JsonResponse {
        $payload = json_decode($request->getContent(), true);
        $polygonPoints = is_array($payload['points'] ?? null) ? $payload['points'] : [];

        return $this->json([
            'results' => $newsletterAudienceMapQuery->findMunicipalityChoicesWithinPolygon($polygonPoints),
        ]);
    }

    #[Route('/audience/municipalities/visualization', name: 'audience_municipalities_visualization', methods: ['POST'])]
    public function municipalitiesVisualization(
        Request $request,
        NewsletterAudienceMapQueryInterface $newsletterAudienceMapQuery,
    ): JsonResponse {
        $payload = json_decode($request->getContent(), true);
        $inseeCodes = $this->normalizeStringList($payload['municipalityInseeCodes'] ?? []);
        $shapeLimit = 600;
        $count = count($inseeCodes);
        $shapes = [];
        $points = [];

        if ($count <= $shapeLimit) {
            $shapeInseeCodes = [];

            foreach ($newsletterAudienceMapQuery->findMunicipalityShapesByInseeCodes($inseeCodes, $shapeLimit) as $shape) {
                $shapes[] = [
                    'inseeCode' => $shape->inseeCode,
                    'label' => $shape->label,
                    'geoShape' => $shape->geoShape,
                ];
                $shapeInseeCodes[$shape->inseeCode] = true;
            }

            $missingShapeInseeCodes = array_values(array_filter(
                $inseeCodes,
                static fn (string $inseeCode): bool => !isset($shapeInseeCodes[$inseeCode]),
            ));

            foreach ($newsletterAudienceMapQuery->findMunicipalityPointsByInseeCodes($missingShapeInseeCodes, $shapeLimit) as $point) {
                $points[] = [
                    'inseeCode' => $point->inseeCode,
                    'label' => $point->label,
                    'latitude' => $point->latitude,
                    'longitude' => $point->longitude,
                ];
            }
        } else {
            foreach ($newsletterAudienceMapQuery->findMunicipalityPointsByInseeCodes($inseeCodes, $shapeLimit) as $point) {
                $points[] = [
                    'inseeCode' => $point->inseeCode,
                    'label' => $point->label,
                    'latitude' => $point->latitude,
                    'longitude' => $point->longitude,
                ];
            }
        }

        return $this->json([
            'count' => $count,
            'truncated' => $count > $shapeLimit,
            'shapes' => $shapes,
            'points' => $points,
        ]);
    }

    #[Route('/audience/municipalities/in-departments', name: 'audience_municipalities_in_departments', methods: ['POST'])]
    public function municipalitiesInDepartments(
        Request $request,
        NewsletterAudienceMunicipalityMaterializerInterface $newsletterAudienceMunicipalityMaterializer,
        NewsletterAudienceOptionsQueryInterface $newsletterAudienceOptionsQuery,
    ): JsonResponse {
        $payload = json_decode($request->getContent(), true);

        return $this->json([
            'results' => $this->buildMunicipalityResults(
                $newsletterAudienceMunicipalityMaterializer->materialize(new NewsletterAudienceFilter(
                    departmentCodes: $this->normalizeStringList($payload['departmentCodes'] ?? []),
                )),
                $newsletterAudienceOptionsQuery,
            ),
        ]);
    }

    #[Route('/audience/municipalities/in-regions', name: 'audience_municipalities_in_regions', methods: ['POST'])]
    public function municipalitiesInRegions(
        Request $request,
        NewsletterAudienceMunicipalityMaterializerInterface $newsletterAudienceMunicipalityMaterializer,
        NewsletterAudienceOptionsQueryInterface $newsletterAudienceOptionsQuery,
    ): JsonResponse {
        $payload = json_decode($request->getContent(), true);

        return $this->json([
            'results' => $this->buildMunicipalityResults(
                $newsletterAudienceMunicipalityMaterializer->materialize(new NewsletterAudienceFilter(
                    regionCodes: $this->normalizeStringList($payload['regionCodes'] ?? []),
                )),
                $newsletterAudienceOptionsQuery,
            ),
        ]);
    }

    #[Route('/audience/municipalities/in-radius', name: 'audience_municipalities_in_radius', methods: ['POST'])]
    public function municipalitiesInRadius(
        Request $request,
        NewsletterAudienceMunicipalityMaterializerInterface $newsletterAudienceMunicipalityMaterializer,
        NewsletterAudienceOptionsQueryInterface $newsletterAudienceOptionsQuery,
    ): JsonResponse {
        $payload = json_decode($request->getContent(), true);
        $radiusOrigin = NewsletterAudienceRadiusOrigin::from((string) ($payload['radiusOrigin'] ?? NewsletterAudienceRadiusOrigin::HOME->value));

        return $this->json([
            'results' => $this->buildMunicipalityResults(
                $newsletterAudienceMunicipalityMaterializer->materialize(new NewsletterAudienceFilter(
                    radiusKilometers: isset($payload['radiusKilometers']) ? (float) $payload['radiusKilometers'] : null,
                    radiusOrigin: $radiusOrigin,
                    radiusOriginMunicipalityInseeCode: NewsletterAudienceRadiusOrigin::MUNICIPALITY === $radiusOrigin
                        ? ($payload['radiusOriginMunicipalityInseeCode'] ?? null)
                        : null,
                    radiusOriginCustomLatitude: NewsletterAudienceRadiusOrigin::CUSTOM === $radiusOrigin
                        ? $this->nullableFloat($payload['latitude'] ?? null)
                        : null,
                    radiusOriginCustomLongitude: NewsletterAudienceRadiusOrigin::CUSTOM === $radiusOrigin
                        ? $this->nullableFloat($payload['longitude'] ?? null)
                        : null,
                )),
                $newsletterAudienceOptionsQuery,
            ),
        ]);
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request, CreateMailingCampaign $createMailingCampaign, MailingAudienceMaskRepositoryInterface $maskRepository, TranslatorInterface $translator): Response
    {
        $formModel = new CreateMailingCampaignFormModel();
        $form = $this->createForm(CreateMailingCampaignType::class, $formModel);
        $form->handleRequest($request);
        $hasNewsletterMask = null !== $maskRepository->findNewsletterMask();
        if ($form->isSubmitted() && !$hasNewsletterMask && MailingCampaignType::NEWSLETTER === $formModel->campaignType) {
            $form->addError(new FormError($translator->trans('mailing.audience.mask.configure_required', [], 'mailing')));
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $mailingCampaign = $createMailingCampaign(new CreateMailingCampaignInput(
                campaignType: $formModel->campaignType,
                internalTitle: $formModel->internalTitle,
                emailSubject: $formModel->emailSubject,
                publicTitle: $formModel->publicTitle,
                mainText: $formModel->mainText,
                subtitle: $formModel->subtitle,
                callToActionLabel: $formModel->callToActionLabel,
                callToActionUrl: $formModel->callToActionUrl,
                bannerImageFile: $formModel->bannerImageFile,
                preheader: $formModel->preheader,
                introBlocks: [] === $formModel->introBlocks ? null : array_map(
                    static fn (MailingIntroBlockFormModel $block): MailingIntroBlockInput => $block->toInput(),
                    $formModel->introBlocks,
                ),
            ));

            $this->addFlash('success', 'mailing.flash.created');

            return $this->redirectToRoute('mailing_content', [
                'uuid' => $mailingCampaign->getUuid(),
            ]);
        }

        return $this->render(
            'mailing/new.html.twig',
            ['form' => $form->createView(), 'hasNewsletterMask' => $hasNewsletterMask],
            $form->isSubmitted() ? new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY) : null,
        );
    }

    #[Route('/{uuid}/content', name: 'content', methods: ['GET', 'POST'])]
    public function content(
        Uuid $uuid,
        Request $request,
        GetMailingCampaign $getMailingCampaign,
        UpdateMailingCampaign $updateMailingCampaign,
        NewsletterAudienceResolverInterface $newsletterAudienceResolver,
        LoggerInterface $logger,
    ): Response {
        $mailingCampaign = $getMailingCampaign($uuid);

        if (null === $mailingCampaign) {
            throw $this->createNotFoundException();
        }

        $formModel = EditMailingCampaignFormModel::fromMailingCampaign($mailingCampaign);
        $campaignLocked = !$mailingCampaign->isEditable();
        $form = $this->createForm(EditMailingCampaignType::class, $formModel, [
            'locked' => $campaignLocked,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $campaignLocked) {
            $this->addFlash('error', 'mailing.flash.locked');

            return $this->redirectToRoute('mailing_content', [
                'uuid' => $mailingCampaign->getUuid(),
            ]);
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $updateMailingCampaign($mailingCampaign, new UpdateMailingCampaignInput(
                campaignType: $formModel->campaignType,
                sections: $formModel->usesStructuredContent ? array_map(static fn (MailingSectionFormModel $section): array => $section->toInput(), $formModel->sections) : null,
                internalTitle: $formModel->internalTitle,
                emailSubject: $formModel->emailSubject,
                publicTitle: $formModel->publicTitle,
                mainText: $formModel->mainText,
                subtitle: $formModel->subtitle,
                callToActionLabel: $formModel->callToActionLabel,
                callToActionUrl: $formModel->callToActionUrl,
                bannerImageFile: $formModel->bannerImageFile,
                removeBannerImage: $formModel->removeBannerImage,
                templateKey: $formModel->templateKey,
                preheader: $formModel->preheader,
                introBlocks: [] === $formModel->introBlocks ? null : array_map(
                    static fn (MailingIntroBlockFormModel $block): MailingIntroBlockInput => $block->toInput(),
                    $formModel->introBlocks,
                ),
            ));

            $this->addFlash('success', 'mailing.flash.updated');

            return $this->redirectToRoute('mailing_content', [
                'uuid' => $mailingCampaign->getUuid(),
            ]);
        }

        if ($form->isSubmitted()) {
            foreach ($form->getErrors(true) as $formError) {
                if ('mailing.form.intro_image_required' !== $formError->getMessageTemplate()) {
                    continue;
                }

                $uploadErrors = $_FILES[$form->getName()]['error']['introBlocks'] ?? [];
                $logger->warning('Mailing intro image missing after form submission', [
                    'upload_errors' => is_array($uploadErrors) ? array_values(array_map(
                        static fn (mixed $blockErrors): mixed => is_array($blockErrors) ? ($blockErrors['imageFile'] ?? null) : null,
                        $uploadErrors,
                    )) : [],
                    'upload_max_filesize' => ini_get('upload_max_filesize'),
                    'post_max_size' => ini_get('post_max_size'),
                    'content_length' => $request->headers->get('content-length'),
                ]);

                break;
            }
        }

        $audienceRecipientCount = null;

        if ($mailingCampaign->getAudienceFilter()->hasActiveCriteria()) {
            try {
                $audienceRecipientCount = $newsletterAudienceResolver->resolve($mailingCampaign->getAudienceFilter(), 1, $mailingCampaign->getCampaignType())->getTotal();
            } catch (InvalidArgumentException) {
                $audienceRecipientCount = null;
            }
        }

        return $this->render(
            'mailing/content.html.twig',
            [
                'campaign' => $mailingCampaign,
                'hasAudienceCriteria' => $mailingCampaign->getAudienceFilter()->hasActiveCriteria(),
                'audienceRecipientCount' => $audienceRecipientCount,
                'campaignLocked' => $campaignLocked,
                'form' => $form->createView(),
                'formSubmitted' => $form->isSubmitted(),
            ],
            $form->isSubmitted() ? new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY) : null,
        );
    }

    #[Route('/{uuid}/audience', name: 'audience', methods: ['GET'])]
    public function audience(
        Uuid $uuid,
        Request $request,
        GetMailingCampaign $getMailingCampaign,
        ListMailingAudienceMasks $listMailingAudienceMasks,
    ): Response {
        $mailingCampaign = $getMailingCampaign($uuid);

        if (null === $mailingCampaign) {
            throw $this->createNotFoundException();
        }

        $audienceMaskForm = $this->createForm(
            MailingAudienceMaskType::class,
            new MailingAudienceMaskFormModel(),
            [
                'action' => $this->generateUrl('mailing_audience_mask_save_from_campaign', [
                    'campaignUuid' => $mailingCampaign->getUuid(),
                ]),
            ],
        );

        return $this->render('mailing/audience.html.twig', [
            'campaign' => $mailingCampaign,
            'campaignLocked' => !$mailingCampaign->isEditable(),
            'returnTo' => $request->query->getString('returnTo'),
            'audienceMasks' => $listMailingAudienceMasks(),
            'audienceMaskForm' => $audienceMaskForm->createView(),
        ]);
    }

    #[Route('/{uuid}/audience/extend', name: 'audience_extend', methods: ['GET'])]
    public function extendAudience(
        Uuid $uuid,
        Request $request,
        GetMailingCampaign $getMailingCampaign,
        GetMailingAudienceMask $getMailingAudienceMask,
        ListMailingAudienceMasks $listMailingAudienceMasks,
    ): Response {
        $mailingCampaign = $getMailingCampaign($uuid);

        if (null === $mailingCampaign) {
            throw $this->createNotFoundException();
        }

        if (!$mailingCampaign->canExtendAudience()) {
            $this->addFlash('error', 'mailing.flash.audience_extension_not_allowed');

            return $this->redirectToRoute('mailing_index');
        }

        $audienceExtensionResult = $request->getSession()->get('mailing.audience_extension_result');
        $request->getSession()->remove('mailing.audience_extension_result');
        $selectedAudienceMask = null;
        $selectedAudienceMaskUuid = $request->query->getString('mask');

        if ('' !== $selectedAudienceMaskUuid && Uuid::isValid($selectedAudienceMaskUuid)) {
            $selectedAudienceMask = $getMailingAudienceMask(Uuid::fromString($selectedAudienceMaskUuid));
            $selectedAudienceMaskUuid = $selectedAudienceMask?->getUuid()->toRfc4122() ?? '';
        } else {
            $selectedAudienceMaskUuid = '';
        }

        return $this->render('mailing/audience_extend.html.twig', [
            'campaign' => $mailingCampaign,
            'returnTo' => $request->query->getString('returnTo'),
            'audienceExtensionResult' => is_array($audienceExtensionResult) ? $audienceExtensionResult : null,
            'audienceMasks' => $listMailingAudienceMasks(),
            'selectedAudienceMask' => $selectedAudienceMask,
            'selectedAudienceMaskUuid' => $selectedAudienceMaskUuid,
        ]);
    }

    #[Route('/{uuid}/preview', name: 'preview', methods: ['GET'])]
    public function preview(
        Uuid $uuid,
        GetMailingCampaign $getMailingCampaign,
        NewsletterRendererInterface $newsletterRenderer,
        NewsletterAudienceResolverInterface $newsletterAudienceResolver,
    ): Response {
        $mailingCampaign = $getMailingCampaign($uuid);

        if (null === $mailingCampaign) {
            throw $this->createNotFoundException();
        }

        $activeRecommendationCount = count($mailingCampaign->getVisibleRecommendations());

        $audienceRecipientCount = null;

        if ($mailingCampaign->getAudienceFilter()->hasActiveCriteria()) {
            try {
                $audienceRecipientCount = $newsletterAudienceResolver->resolve($mailingCampaign->getAudienceFilter(), 1, $mailingCampaign->getCampaignType())->getTotal();
            } catch (InvalidArgumentException) {
                $audienceRecipientCount = null;
            }
        }

        return $this->render('mailing/preview.html.twig', [
            'campaign' => $mailingCampaign,
            'renderedNewsletter' => $newsletterRenderer->render($mailingCampaign),
            'activeRecommendationCount' => $activeRecommendationCount,
            'hasAudienceCriteria' => $mailingCampaign->getAudienceFilter()->hasActiveCriteria(),
            'audienceRecipientCount' => $audienceRecipientCount,
        ]);
    }

    #[Route('/{uuid}/send', name: 'send', methods: ['GET', 'POST'])]
    public function send(
        Uuid $uuid,
        Request $request,
        GetMailingCampaign $getMailingCampaign,
        NewsletterAudienceResolverInterface $newsletterAudienceResolver,
        MailingCampaignRepositoryInterface $campaignRepository,
        OutreachAudiencePolicy $outreachAudiencePolicy,
        SendMailingCampaign $sendMailingCampaign,
        MailingDeliveryOverviewReader $deliveryOverviewReader,
    ): Response {
        $mailingCampaign = $getMailingCampaign($uuid);

        if (null === $mailingCampaign) {
            throw $this->createNotFoundException();
        }

        $settingsForm = null;
        if (MailingCampaignType::OUTREACH === $mailingCampaign->getCampaignType() && $mailingCampaign->isEditable()) {
            $settings = new OutreachSettingsFormModel($mailingCampaign->getOutreachExclusionWeeks());
            $settingsForm = $this->createForm(OutreachSettingsType::class, $settings);
            $settingsForm->handleRequest($request);
            if ($settingsForm->isSubmitted()) {
                if ($settingsForm->isValid()) {
                    $mailingCampaign->setOutreachExclusionWeeks($settings->weeks);
                    $campaignRepository->save($mailingCampaign);
                    $this->addFlash('success', 'mailing.outreach.settings_saved');

                    return $this->redirectToRoute('mailing_send', ['uuid' => $uuid]);
                }
            }
        }
        $excludedRecipientCount = 0;
        $audienceResolution = null;
        $audienceError = null;
        $estimatedLastDispatchAt = null;
        $deliveryProgress = null;
        if ($mailingCampaign->isEditable()) {
            try {
                $audienceResolution = $newsletterAudienceResolver->resolve($mailingCampaign->getAudienceFilter(), campaignType: $mailingCampaign->getCampaignType());
                $selection = $outreachAudiencePolicy->select($mailingCampaign, $audienceResolution->getRecipients(), new DateTimeImmutable());
                $excludedRecipientCount = $selection->excludedRecipientCount;
                $audienceResolution = new NewsletterAudienceResolution(count($selection->recipients), array_slice($selection->recipients, 0, 10), $audienceResolution->getDirectoryCount(), $audienceResolution->getSubscriberCount(), $audienceResolution->getOverlapCount());
                $estimatedLastDispatchAt = $deliveryOverviewReader->estimateForNewCampaign($audienceResolution->getTotal());
            } catch (InvalidArgumentException) {
                $audienceError = 'mailing.send.invalid_audience';
            }
        } else {
            $deliveryProgress = $deliveryOverviewReader->forCampaigns([$mailingCampaign->getUuid()->toRfc4122()])[$mailingCampaign->getUuid()->toRfc4122()] ?? null;
        }

        if ($request->isMethod('POST') && !($settingsForm?->isSubmitted() ?? false)) {
            if (!$this->isCsrfTokenValid('mailing_send_' . $mailingCampaign->getUuid()->toRfc4122(), (string) $request->request->get('_token'))) {
                throw $this->createAccessDeniedException();
            }

            try {
                $sendMailingCampaign($mailingCampaign);
                $this->addFlash('success', 'mailing.flash.delivery_queued');

                return $this->redirectToRoute('mailing_index');
            } catch (InvalidArgumentException $invalidArgumentException) {
                $message = $invalidArgumentException->getMessage();
                $translationKey = match ($message) {
                    'Mailing campaign audience is empty.' => 'mailing.flash.delivery_empty',
                    'Mailing campaign delivery is already queued.' => 'mailing.flash.delivery_already_queued',
                    default => 'mailing.flash.delivery_failed',
                };
                $this->addFlash('error', $translationKey);

                return $this->redirectToRoute('mailing_send', [
                    'uuid' => $mailingCampaign->getUuid(),
                ]);
            }
        }

        return $this->render('mailing/send.html.twig', [
            'campaign' => $mailingCampaign,
            'outreachSettingsForm' => $settingsForm?->createView(),
            'excludedRecipientCount' => $excludedRecipientCount,
            'audienceResolution' => $audienceResolution,
            'audienceError' => $audienceError,
            'deliveryProgress' => $deliveryProgress,
            'estimatedLastDispatchAt' => $estimatedLastDispatchAt,
            'queueWillUseCron' => true,
            'csrfToken' => $this->container->get('security.csrf.token_manager')->getToken('mailing_send_' . $mailingCampaign->getUuid()->toRfc4122())->getValue(),
        ]);
    }

    #[Route('/{uuid}/stop', name: 'stop', methods: ['POST'])]
    public function stop(
        Uuid $uuid,
        Request $request,
        GetMailingCampaign $getMailingCampaign,
        StopMailingCampaignDelivery $stopMailingCampaignDelivery,
    ): Response {
        $mailingCampaign = $getMailingCampaign($uuid);

        if (null === $mailingCampaign) {
            throw $this->createNotFoundException();
        }

        if (!$this->isCsrfTokenValid('mailing_stop_' . $mailingCampaign->getUuid()->toRfc4122(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        try {
            $stopMailingCampaignDelivery($mailingCampaign);
            $this->addFlash('success', 'mailing.flash.delivery_stopped');
            $this->addFlash('info', 'mailing.flash.delivery_stopped_details');
        } catch (InvalidArgumentException) {
            $this->addFlash('error', 'mailing.flash.delivery_stop_failed');
        }

        return $this->redirectToRoute('mailing_index');
    }

    #[Route('/{uuid}/delete', name: 'delete', methods: ['POST'])]
    public function delete(
        Uuid $uuid,
        Request $request,
        GetMailingCampaign $getMailingCampaign,
        DeleteMailingCampaign $deleteMailingCampaign,
    ): Response {
        $mailingCampaign = $getMailingCampaign($uuid);

        if (null === $mailingCampaign) {
            throw $this->createNotFoundException();
        }

        if (!$this->isCsrfTokenValid('mailing_delete_' . $mailingCampaign->getUuid()->toRfc4122(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        try {
            $deleteMailingCampaign($mailingCampaign);
            $this->addFlash('success', 'mailing.flash.deleted');
        } catch (InvalidArgumentException) {
            $this->addFlash('error', 'mailing.flash.delete_failed');
        }

        return $this->redirectToRoute('mailing_index');
    }

    #[Route('/{uuid}/test', name: 'test', methods: ['GET', 'POST'])]
    public function test(
        Uuid $uuid,
        Request $request,
        GetMailingCampaign $getMailingCampaign,
        SendMailingCampaignTest $sendMailingCampaignTest,
    ): Response {
        $mailingCampaign = $getMailingCampaign($uuid);

        if (null === $mailingCampaign) {
            throw $this->createNotFoundException();
        }

        $formModel = new MailingTestFormModel();
        $user = $this->getUser();

        if ($user instanceof UserInterface) {
            $formModel->recipientEmail = $user->getUserIdentifier();
        }

        $campaignLocked = !$mailingCampaign->isEditable();
        $form = $this->createForm(MailingTestType::class, $formModel, [
            'locked' => $campaignLocked,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $campaignLocked) {
            $this->addFlash('error', 'mailing.flash.locked');

            return $this->redirectToRoute('mailing_test', [
                'uuid' => $mailingCampaign->getUuid(),
            ]);
        }

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $sendMailingCampaignTest($mailingCampaign, $formModel->recipientEmail);
                $this->addFlash('success', 'mailing.flash.test_queued');

                return $this->redirectToRoute('mailing_index');
            } catch (Throwable) {
                $this->addFlash('error', 'mailing.flash.test_failed');
            }
        }

        return $this->render(
            'mailing/test.html.twig',
            [
                'campaign' => $mailingCampaign,
                'campaignLocked' => $campaignLocked,
                'form' => $form->createView(),
            ],
            $form->isSubmitted() ? new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY) : null,
        );
    }

    /**
     * @param list<string> $inseeCodes
     *
     * @return list<array{value: string, label: string}>
     */
    private function buildMunicipalityResults(
        array $inseeCodes,
        NewsletterAudienceOptionsQueryInterface $newsletterAudienceOptionsQuery,
    ): array {
        $labelsByInseeCode = $newsletterAudienceOptionsQuery->getMunicipalityLabelsByInseeCodes($inseeCodes);
        $results = [];

        foreach ($inseeCodes as $inseeCode) {
            $results[] = [
                'value' => $inseeCode,
                'label' => $labelsByInseeCode[$inseeCode] ?? $inseeCode,
            ];
        }

        usort($results, static fn (array $left, array $right): int => $left['label'] <=> $right['label']);

        return $results;
    }

    /**
     * @return list<string>
     */
    private function normalizeStringList(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(
            static fn (mixed $item): string => is_string($item) ? trim($item) : '',
            $value,
        ))));
    }

    private function nullableFloat(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}
