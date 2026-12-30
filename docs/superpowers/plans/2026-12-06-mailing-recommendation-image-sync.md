# Mailing Recommendation Image Sync Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Keep the image path on linked campaign recommendations in sync with catalog image changes while the campaign delivery has not started.

**Architecture:** Call a focused method on `MailingCampaignRepositoryInterface` from `UpdateNewsletterRecommendation` after the catalog save succeeds and only when its image path changed. The Doctrine adapter updates linked recommendation rows in one conditional SQL update, guarded by editable campaign statuses so queued or sent campaigns cannot be changed.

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
- Modify: `jardin-sonore-backend/src/Domain/Repository/MailingCampaignRepositoryInterface.php`
- Modify: `jardin-sonore-backend/src/Infrastructure/Doctrine/Repository/MailingCampaignDoctrineRepository.php`
- Modify: `jardin-sonore-backend/src/Application/Mailing/UpdateNewsletterRecommendation.php`

**Interfaces:**
- Add `synchronizeRecommendationImagePath(Uuid $sourceRecommendationUuid, ?string $imagePath): void` to the campaign repository interface.
- Implement one conditional DBAL update scoped to matching source UUIDs and the statuses `draft`, `ready_for_test`, and `test_sent`.
- In the catalogue update use case, compare old/new image paths, save the catalogue record, and invoke synchronization only after successful save and only when the path changed.

- [ ] Implement the repository operation with bound parameters and no changes to other campaign recommendation fields.
- [ ] Wire the call after a successful catalogue save, retaining existing upload cleanup behavior for catalogue-save failures.
- [ ] Run backend PHP syntax, style and static-analysis checks; inspect the full diff and confirm no migration or production mutation is included.
- [ ] Commit with a conventional commit message, push branch and tag the exact commit before deployment.
- [ ] Deploy backend using the repository deployment procedure and confirm deployment completion.
