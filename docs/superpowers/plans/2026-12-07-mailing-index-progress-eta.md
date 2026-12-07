# Mailing Index and Delivery Progress Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Speed up the mailing index and show sent progress plus an estimated last dispatch date on the send page and index at page refresh.

**Architecture:** Replace per-campaign audience resolution on the index with a small database projection. Aggregate recipient status from the delivery queue. A server-side estimator uses the configured rolling window, batch size, current dispatch timestamps and queued campaigns; Twig displays the resulting read model.

**Tech Stack:** PHP 8.5, Symfony 8.2, Doctrine DBAL, Twig, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-07-mailing-index-progress-eta-design.md`

## Global Constraints

- No automatic refresh; values update on page reload.
- No migration or external delivery in tests.
- Keep UI wording in `translations/mailing+intl-icu.fr.yaml`.
- Do not commit unless the user asks.

## Review Focus

- Multiple campaigns share the window; the estimate must account for work ahead.
- A full current window delays the next available slot.
- `sent` alone counts as delivered; processing, uncertain and failed do not.
- Stopped and finished campaigns have no future dispatch estimate.
- Editing a draft audience still gives a fresh exact count on its detail/confirmation screen.

---

### Task 1: Lightweight index read model

**Files:** `src/Application/Mailing/ListMailingCampaigns.php`, `src/Infrastructure/Doctrine/Repository/MailingCampaignDoctrineRepository.php`, `src/Domain/Repository/MailingCampaignRepositoryInterface.php`, `src/Application/Mailing/MailingCampaignSummary.php`, `templates/mailing/index.html.twig`, corresponding tests.

- [x] Add a failing test that the index listing does not call audience resolution and returns the same title, subject, state and action flags.
- [x] Run it and confirm the missing behavior.
- [x] Implement a database projection for the list and stop resolving every audience in `ListMailingCampaigns`.
- [x] Display configured audience for drafts; show queued total for launched campaigns in Task 2.
- [x] Run the targeted test.

### Task 2: Delivery progress and dispatch estimator

**Files:** `src/Application/Mailing/` new progress DTO and estimator, `src/Infrastructure/Mailing/DoctrineMailingDeliveryQueue.php`, `src/Application/Mailing/MailingDeliveryQueueInterface.php`, corresponding tests.

- [x] Add failing tests for sent percentage, mixed recipient states, full window, shared quota and batch size.
- [x] Run and confirm failures.
- [x] Add grouped recipient counts and recent dispatch timestamps to the overview reader.
- [x] Implement a minute-step estimate of the last batch, using the effective env parameters and the queue's campaign order. Label unavailable cases explicitly.
- [x] Run targeted tests.

### Task 3: Screens and final verification

**Files:** `src/Application/Controller/MailingController.php`, `templates/mailing/index.html.twig`, `templates/mailing/send.html.twig`, `translations/mailing+intl-icu.fr.yaml`, functional tests.

- [x] Add a failing screen test for the index and send page labels and values.
- [x] Run and confirm failure.
- [x] Wire progress into both screens, estimate before sending on the send page, and omit repeated audience resolution after sending.
- [x] Run targeted tests; lint Twig; run the backend suite, style and static analysis.
- [x] Verify that the campaign list uses one SQL query regardless of campaign count and review the diff. Production response time can be checked after deployment.
