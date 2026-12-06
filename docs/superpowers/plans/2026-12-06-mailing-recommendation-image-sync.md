# Mailing Recommendation Image Sync Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Keep the image path on linked campaign recommendations in sync with catalog image changes while the campaign delivery has not started.

**Architecture:** Call a focused method on `MailingCampaignRepositoryInterface` from `UpdateNewsletterRecommendation` only when its image path changed. A Doctrine transaction adapter wraps the catalog save and linked campaign update so either both writes commit or both roll back. The campaign update is one conditional SQL statement guarded by editable statuses.

**Tech Stack:** PHP 8.5, Symfony 8.2, Doctrine DBAL/ORM.

**Spec:** `docs/superpowers/specs/2026-12-06-mailing-recommendation-image-sync-design.md`

## Global Constraints

- Synchronize only `imagePath`; preserve campaign-specific title, tag, text and link.
- Propagate both a new path and `null` when the catalog image is removed.
- Do not update campaigns after delivery has started.
- Do not send mail, change production campaign data manually, or add a migration.

## Review Focus

- Same catalog image path submitted again: do not run propagation unnecessarily.
- Image removed from the catalog: linked editable campaign paths become `null`.
- Campaign delivery status changes while catalog image is edited: SQL status guard excludes delivery-started campaigns.
- Multiple campaigns reference the catalog recommendation: update each matching row.
- Other campaign-specific recommendation fields: remain untouched.

---

### Task 1: Propagate catalog image changes safely

**Files:**
- Create: `jardin-sonore-backend/src/Application/Mailing/NewsletterRecommendationUpdateTransactionInterface.php`
- Create: `jardin-sonore-backend/src/Infrastructure/Mailing/DoctrineNewsletterRecommendationUpdateTransaction.php`
- Modify: `jardin-sonore-backend/src/Domain/Repository/MailingCampaignRepositoryInterface.php`
- Modify: `jardin-sonore-backend/src/Infrastructure/Doctrine/Repository/MailingCampaignDoctrineRepository.php`
- Modify: `jardin-sonore-backend/src/Application/Mailing/UpdateNewsletterRecommendation.php`

**Interfaces:**
- Add `synchronizeRecommendationImagePath(Uuid $sourceRecommendationUuid, ?string $imagePath): void` to the campaign repository interface.
- Implement one conditional DBAL update scoped to matching source UUIDs and the statuses `draft`, `ready_for_test`, and `test_sent`.
- Add a transaction port and Doctrine adapter so saving the catalogue record and synchronizing linked campaigns commit or roll back together.
- In the catalogue update use case, compare old/new image paths and synchronize only when the path changed; delete the newly uploaded file if any operation fails.

- [x] Implement the repository operation with bound parameters and no changes to other campaign recommendation fields.
- [x] Wrap catalog save and image synchronization in one transaction; clean up a newly uploaded image on any failure.
- [x] Run backend PHP syntax, style and static-analysis checks; inspect the full diff and confirm no migration or production mutation is included.

### Task 2: Add article breadcrumbs and preserve intended menu levels

**Files:**
- Modify: `jardin-sonore-client/src/app/articles/[slug]/page.tsx`
- Modify: `jardin-sonore-client/src/components/ArticleReading.tsx`
- Modify: `jardin-sonore-client/src/components/Breadcrumbs.tsx`
- Modify: `jardin-sonore-client/src/lib/public-breadcrumbs.ts`
- Modify: `jardin-sonore-client/src/i18n/dictionaries/fr.ts`
- Inspect only: `jardin-sonore-backend/templates/internal/base.html.twig`

**Interfaces:**
- Keep public Articles in the Discover menu on mobile.
- Keep the backoffice Articles link at its existing first level.
- Reuse Breadcrumbs for an accessible localized breadcrumb on public article details only: home, Articles index, current article title.

- [x] Confirm the public menu keeps Articles under Discover and the backoffice Articles link is a level-one link.
- [x] Extend the breadcrumb resolver with the Articles index route and a dynamic current label.
- [x] Add an optional breadcrumb to `ArticleReading`, enabled on public detail pages and omitted from the editor preview.
- [x] Run client lint and production build; confirm the article preview has no breadcrumb.
- [ ] Commit with a conventional commit message, push branch and tag the exact commit before deployment.
- [ ] Deploy the backend and client with the repository deployment procedures and confirm both deployments.
