<?php

declare(strict_types=1);

namespace App\Application\Mcp;

use App\Infrastructure\Google\GoogleCalendarConflictException;
use DateTimeImmutable;
use DomainException;
use InvalidArgumentException;
use JsonException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Throwable;

final readonly class WriteToolRegistry
{
    public function __construct(
        private MailReader $mailReader,
        private ProjectFollowupWriter $projectFollowupWriter,
        #[Autowire('%app.mcp.write_enabled%')] private bool $writeEnabled,
        private ?MailDraftWriter $mailDraftWriter = null,
        #[Autowire('%app.mcp.draft_write_enabled%')] private bool $draftWriteEnabled = false,
        private ?MailDraftEditor $mailDraftEditor = null,
        #[Autowire('%app.mcp.draft_edit_enabled%')] private bool $draftEditEnabled = false,
        private ?StandaloneMailDraftWriter $standaloneMailDraftWriter = null,
        #[Autowire('%app.mcp.draft_compose_enabled%')] private bool $draftComposeEnabled = false,
        private ?MailingDraftManager $mailingDraftManager = null,
        #[Autowire('%app.mcp.mailing_write_enabled%')] private bool $mailingWriteEnabled = false,
        private ?ProjectScheduleManager $projectScheduleManager = null,
        #[Autowire('%app.mcp.project_schedule_write_enabled%')] private bool $projectScheduleWriteEnabled = false,
        private ?StandaloneMailDraftEditor $standaloneMailDraftEditor = null,
        private ?McpMailingRecommendations $mcpMailingRecommendations = null,
        private ?ProjectNoteWriter $projectNoteWriter = null,
        private ?McpSessionCatalog $mcpSessionCatalog = null,
        #[Autowire('%app.mcp.catalog_write_enabled%')] private bool $catalogWriteEnabled = false,
        private ?ProjectQuoteManager $projectQuoteManager = null,
        #[Autowire('%app.mcp.quote_write_enabled%')] private bool $quoteWriteEnabled = false,
        private ?GeneralMailDraftEditor $generalMailDraftEditor = null,
        private ?PersonalNotificationSender $personalNotificationSender = null,
        #[Autowire('%app.mcp.personal_notification_enabled%')] private bool $personalNotificationEnabled = false,
        private ?ProjectInvoiceManager $projectInvoiceManager = null,
        #[Autowire('%app.mcp.invoice_write_enabled%')] private bool $invoiceWriteEnabled = false,
        private ?McpSessionWriter $mcpSessionWriter = null,
        #[Autowire('%app.mcp.session_write_enabled%')] private bool $sessionWriteEnabled = false,
        private ?McpSessionWriteCoordinator $sessionWriteCoordinator = null,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function definitions(): array
    {
        return [
            [
                'name' => 'send_personal_notification',
                'description' => 'Send a reminder or digest through the backend. Optional recipient selects one valid email address; when omitted, the server-configured personal address is used. The sender always remains the backend configured address. Intended for authorized scheduled tasks; no per-occurrence interactive confirmation is required by this tool. Use a stable requestId for one task occurrence and reuse it on retries; use a different key for the next occurrence. A changed recipient with the same key conflicts. accepted means SMTP acceptance, not delivery. sending/uncertain means do not resend under a new key. Optional attachments accepts filename/mimeType/base64 files (10 files, 5 MiB each, 10 MiB total). Changed files with the same requestId conflict; an identical retry never sends again. No server paths or file URLs. Limited to 10 new requests per hour. HTML is filtered.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'requestId' => ['type' => 'string', 'pattern' => '^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$'],
                    'recipient' => ['type' => 'string', 'format' => 'email', 'minLength' => 3, 'maxLength' => 254],
                    'subject' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                    'body' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 10000],
                    'htmlBody' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 20000],
                    'attachments' => $this->attachmentSchema(),
                ], 'required' => ['requestId', 'subject', 'body'], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => true, 'idempotentHint' => true],
            ],
            [
                'name' => 'create_mail_draft',
                'description' => 'After explicit user confirmation, create a standalone draft with recipient, subject, text body, optional safe HTML and attachments. This never sends. A saved result is verified by rereading the stored content and returns its real subject, canonical draftMessageId, MIME messageId and revision. Both ID formats work for reading/editing. Repeating identical inputs returns the existing draft without overwriting it. On verification_failed, inspect the returned draft; do not create another copy.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'recipient' => ['type' => 'string', 'format' => 'email', 'minLength' => 3, 'maxLength' => 254],
                        'subject' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                        'body' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 10000],
                        'htmlBody' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 20000],
                        'attachments' => $this->attachmentSchema(),
                    ],
                    'required' => ['recipient', 'subject', 'body'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'update_mail_draft',
                'description' => 'After a separate explicit user confirmation, replace the MCP-created reply draft linked to the verified source mail with a complete text body and optional safe HTML body. Read it first and pass its current draftMessageId and revision. Omitted attachments are preserved. attachments adds filename/mimeType/base64 files (10 files, 5 MiB each, 10 MiB total); removeAttachmentIds removes exact files by IDs returned when reading the draft. To/Cc/Bcc and reply headers are preserved. Retry an interrupted update with exactly the same files and removal IDs. For attachment-only edits on any manual or MCP draft, use update_standalone_mail_draft. The old draft remains if replacement cannot be verified. This never sends email.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'mailReference' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 1024],
                        'draftMessageId' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                        'revision' => ['type' => 'string', 'minLength' => 64, 'maxLength' => 64],
                        'body' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 10000],
                        'htmlBody' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 20000],
                        'attachments' => $this->attachmentSchema(),
                        'removeAttachmentIds' => ['type' => 'array', 'maxItems' => 10, 'items' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$']],
                    ],
                    'required' => ['mailReference', 'draftMessageId', 'revision', 'body'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'update_standalone_mail_draft',
                'description' => 'Edit any manual or MCP draft in the configured Drafts folder. Read it first and supply the current draftMessageId and full revision. Omitted fields are preserved. attachments adds filename/mimeType/base64 files (10 files, 5 MiB each, 10 MiB total); removeAttachmentIds removes exact files from the read result. htmlBody:null removes HTML. recipient sets one To address; recipients sets all To addresses. No email is sent. saved returns the replacement canonical draftMessageId and MIME messageId, both usable directly. replacement_saved_cleanup_pending means replacement verified but old removal unconfirmed: retry exactly the original arguments to finish cleanup without a new append. verification_failed leaves the original intact: inspect replacementDraftMessageId, do not blindly create a copy. On missing IDs, search_mail_drafts again.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'draftMessageId' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                        'revision' => ['type' => 'string', 'minLength' => 64, 'maxLength' => 64],
                        'body' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 10000],
                        'htmlBody' => ['type' => ['string', 'null'], 'minLength' => 1, 'maxLength' => 20000],
                        'subject' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                        'recipient' => ['type' => 'string', 'format' => 'email'],
                        'recipients' => ['type' => 'array', 'maxItems' => 50, 'items' => ['type' => 'string', 'format' => 'email']],
                        'cc' => ['type' => 'array', 'maxItems' => 50, 'items' => ['type' => 'string', 'format' => 'email']],
                        'bcc' => ['type' => 'array', 'maxItems' => 50, 'items' => ['type' => 'string', 'format' => 'email']],
                        'attachments' => $this->attachmentSchema(),
                        'removeAttachmentIds' => ['type' => 'array', 'maxItems' => 10, 'items' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$']],
                    ],
                    'required' => ['draftMessageId', 'revision'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'save_mail_draft',
                'description' => 'After a separate explicit user confirmation, save one reply draft with a text body, optional safe HTML body and attachments (filename/mimeType/base64; 10 files, 5 MiB each, 10 MiB total) to the configured IMAP Drafts folder. Do not use this for self-sent digests or reminders. The recipient and subject come from the verified source mail. Set replyAll=true when the user asks to reply to all: original To and Cc recipients are included, excluding this mailbox and duplicates. Existing drafts are never changed by retrying; use update_standalone_mail_draft with recipients/cc to change an existing draft. This never sends; repeating the same source does not overwrite an edited draft or change its attachments. Read the existing draft and edit it to add/remove files.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'replyAll' => ['type' => 'boolean', 'default' => false],
                        'mailReference' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 1024],
                        'body' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 10000],
                        'htmlBody' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 20000],
                        'attachments' => $this->attachmentSchema(),
                    ],
                    'required' => ['mailReference', 'body'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'record_mail_summary',
                'description' => 'After explicit user confirmation, add a summary of a verified mail to one exact commercial project. Never infer projectId. Repeating the same project and mail returns the existing note.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'projectId' => ['type' => 'integer', 'minimum' => 1],
                        'mailReference' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 1024],
                        'summary' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 10000],
                    ],
                    'required' => ['projectId', 'mailReference', 'summary'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'create_project_note',
                'description' => 'After separate explicit user confirmation, add one free note to the timeline of an exact commercial project. Read the project first. Format content as a small HTML fragment, never Markdown: use <strong>bold</strong>, <em>italic</em>, <br> or <br><br> for line/paragraph breaks, and <a href="https://example.com">link text</a> for HTTP(S) links. Markdown such as **bold** is displayed literally. Optional colored text may use <span style="color:#47664B">text</span>; only #A64D43, #692019 and #47664B are kept. Plain text is also accepted. Supply a stable requestId for retries. This does not require a source mail and does not create a task.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'projectId' => ['type' => 'integer', 'minimum' => 1],
                    'requestId' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100],
                    'content' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 10000],
                    'occurredOn' => ['type' => 'string', 'format' => 'date'],
                ], 'required' => ['projectId', 'requestId', 'content'], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'create_project_reminder',
                'description' => 'After separate explicit user confirmation, add one dated open reminder to an exact commercial project and verified source mail. Repeating the same project and mail returns the existing reminder.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'projectId' => ['type' => 'integer', 'minimum' => 1],
                        'mailReference' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 1024],
                        'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                        'dueOn' => ['type' => 'string', 'format' => 'date'],
                        'dueTime' => ['type' => ['string', 'null'], 'pattern' => '^([01][0-9]|2[0-3]):[0-5][0-9]$'],
                    ],
                    'required' => ['projectId', 'mailReference', 'title', 'dueOn'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'create_mailing_draft',
                'description' => 'After explicit confirmation in the client, create a mailing campaign draft. Explicitly choose campaignType newsletter or outreach. Supply required requestId, campaignType, internalTitle, emailSubject and publicTitle, plus content via structuredContent (preferred), introBlocks or mainText. Newsletter sections are editorial, monthly_idea, jardin_sonore and recommendations; outreach sections are proposal, approach and recommendations. Do not mix section families. Rich HTML supports strong/em/br, HTTP(S) links and only the three documented text colors; use dedicated blocks for images, quotes, lists and published article references. New newsletters require the configured reserved newsletter audience mask. Supply a stable requestId so retries return the same draft. Search or create reusable catalog recommendations separately, then attach them with add_catalog_recommendation_to_mailing. Never sends, schedules, or test-sends a mailing.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'requestId' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100],
                    'internalTitle' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                    'emailSubject' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                    'publicTitle' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                    'mainText' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 20000],
                    'preheader' => ['type' => ['string', 'null'], 'maxLength' => 255],
                    'subtitle' => ['type' => ['string', 'null'], 'maxLength' => 255],
                    'outreachExclusionWeeks' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 520],
                    'campaignType' => ['type' => 'string', 'enum' => ['newsletter', 'outreach']],
                    'structuredContent' => $this->mailingContentSchema(),
                    'introBlocks' => $this->mailingBlocksSchema(),
                    'callToActionLabel' => ['type' => ['string', 'null'], 'maxLength' => 255],
                    'callToActionUrl' => ['type' => ['string', 'null'], 'maxLength' => 2048],
                    'audienceMaskUuid' => ['type' => 'string', 'format' => 'uuid'],
                ], 'required' => ['requestId', 'campaignType', 'internalTitle', 'emailSubject', 'publicTitle'], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'update_mailing_draft',
                'description' => 'After explicit confirmation in the client, update a mailing by exact UUID and current revision from get_mailing_campaign. Only campaigns whose delivery has not started can be edited. Omitted mailing fields and structured sections stay unchanged. Every supplied section requires enabled and the full ordered blocks array; stable block IDs preserve omitted block fields, and existing block kinds cannot change. Retain every existing image/split block. For structured campaigns edit structuredContent, never mainText or introBlocks. Read the current campaignType and keep its corresponding section names. Read published article IDs with search_articles before attaching; article references are resolved again on edit. The recommendations array is the complete ordered set of existing campaign copies: keep their recommendationUuid values to edit or reorder; omit one to detach it. Add a catalog recommendation with the separate attach tool. Never sends, schedules, or test-sends a mailing.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'campaignUuid' => ['type' => 'string', 'format' => 'uuid'],
                    'revision' => ['type' => 'string', 'minLength' => 64, 'maxLength' => 64],
                    'internalTitle' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                    'emailSubject' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                    'publicTitle' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                    'preheader' => ['type' => ['string', 'null'], 'maxLength' => 255],
                    'subtitle' => ['type' => ['string', 'null'], 'maxLength' => 255],
                    'mainText' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 20000],
                    'outreachExclusionWeeks' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 520],
                    'campaignType' => ['type' => 'string', 'enum' => ['newsletter', 'outreach']],
                    'structuredContent' => $this->mailingContentSchema(),
                    'introBlocks' => $this->mailingBlocksSchema(),
                    'callToActionLabel' => ['type' => ['string', 'null'], 'maxLength' => 255],
                    'callToActionUrl' => ['type' => ['string', 'null'], 'maxLength' => 2048],
                    'audienceMaskUuid' => ['type' => ['string', 'null'], 'format' => 'uuid'],
                    'recommendations' => ['type' => 'array', 'maxItems' => 10, 'items' => ['type' => 'object', 'properties' => ['recommendationUuid' => ['type' => 'string', 'format' => 'uuid'], 'sourceRecommendationUuid' => ['type' => ['string', 'null'], 'format' => 'uuid'], 'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255], 'tag' => ['type' => ['string', 'null'], 'maxLength' => 255], 'text' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 10000], 'url' => ['type' => ['string', 'null'], 'maxLength' => 2048], 'linkLabel' => ['type' => ['string', 'null'], 'maxLength' => 255], 'imagePath' => ['type' => ['string', 'null']], 'position' => ['type' => 'integer'], 'active' => ['type' => 'boolean']], 'required' => ['recommendationUuid', 'title', 'text'], 'additionalProperties' => false]],
                ], 'required' => ['campaignUuid', 'revision'], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false],
            ],
            ...$this->mailingRecommendationDefinitions(),
            ...$this->sessionCatalogDefinitions(),
            [
                'name' => 'create_session_family',
                'description' => 'After explicit confirmation, create a session family with existing theme UUIDs. Reuse requestId for retries.',
                'inputSchema' => ['type' => 'object', 'properties' => ['requestId' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 128], 'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255], 'themeUuids' => ['type' => 'array', 'maxItems' => 50, 'items' => ['type' => 'string', 'format' => 'uuid']]], 'required' => ['requestId', 'name', 'themeUuids'], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false, 'idempotentHint' => true],
            ],
            [
                'name' => 'update_session_family',
                'description' => 'After explicit confirmation, update a family name and its full set of themes using its current revision from get_session_family.',
                'inputSchema' => ['type' => 'object', 'properties' => ['uuid' => ['type' => 'string', 'format' => 'uuid'], 'revision' => ['type' => 'string', 'minLength' => 64, 'maxLength' => 64], 'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255], 'themeUuids' => ['type' => 'array', 'maxItems' => 50, 'items' => ['type' => 'string', 'format' => 'uuid']]], 'required' => ['uuid', 'revision', 'name', 'themeUuids'], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'assign_session_family',
                'description' => 'After explicit confirmation, assign or detach a draft session from a family using its current revision. Does not change establishments or publication.',
                'inputSchema' => ['type' => 'object', 'properties' => ['uuid' => ['type' => 'string', 'format' => 'uuid'], 'revision' => ['type' => 'string', 'minLength' => 64, 'maxLength' => 64], 'familyUuid' => ['type' => ['string', 'null'], 'format' => 'uuid']], 'required' => ['uuid', 'revision', 'familyUuid'], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'update_session_element',
                'description' => 'After explicit confirmation, update selected fields of one element in a draft, using the current session revision. Changes to shared repertoire content require the catalog tool.',
                'inputSchema' => ['type' => 'object', 'properties' => ['uuid' => ['type' => 'string', 'format' => 'uuid'], 'revision' => ['type' => 'string', 'minLength' => 64, 'maxLength' => 64], 'sequenceUuid' => ['type' => 'string', 'format' => 'uuid'], 'changes' => ['type' => 'object', 'properties' => ['title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255], 'subtitle' => ['type' => ['string', 'null'], 'maxLength' => 255], 'type' => ['enum' => ['warmup', 'nursery_rhyme', 'fingerplay', 'soundtrack', 'manipulation', 'movement', 'closing', 'free']], 'showLyricsByDefault' => ['type' => 'boolean'], 'body' => ['type' => 'string', 'maxLength' => 20000], 'lyrics' => ['type' => ['string', 'null'], 'maxLength' => 20000], 'gestures' => ['type' => ['string', 'null'], 'maxLength' => 20000], 'role' => ['type' => ['string', 'null'], 'maxLength' => 255]], 'additionalProperties' => false]], 'required' => ['uuid', 'revision', 'sequenceUuid', 'changes'], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'create_session_file_media',
                'description' => 'After explicit confirmation, upload a file supplied by the user into the reusable media catalog. Maximum 5 MiB; PDF, MP3, WAV, OGG, FLAC, JPEG, PNG, WebP or MP4. Reuse requestId only to check for an existing result. This does not attach it to a session.',
                'inputSchema' => ['type' => 'object', 'properties' => ['requestId' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 128], 'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255], 'type' => ['enum' => ['soundtrack', 'ambient_sound', 'score', 'video', 'link', 'tutorial']], 'filename' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255], 'base64' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 6990508]], 'required' => ['requestId', 'title', 'type', 'filename', 'base64'], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'attach_session_element_instrument',
                'description' => 'After explicit confirmation, attach an existing active instrument to an element of a draft session using its current revision.',
                'inputSchema' => ['type' => 'object', 'properties' => ['uuid' => ['type' => 'string', 'format' => 'uuid'], 'revision' => ['type' => 'string', 'minLength' => 64, 'maxLength' => 64], 'sequenceUuid' => ['type' => 'string', 'format' => 'uuid'], 'instrumentUuid' => ['type' => 'string', 'format' => 'uuid']], 'required' => ['uuid', 'revision', 'sequenceUuid', 'instrumentUuid'], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'attach_session_element_media',
                'description' => 'After explicit confirmation, attach an existing active catalog media to an element of a draft session using its current revision.',
                'inputSchema' => ['type' => 'object', 'properties' => ['uuid' => ['type' => 'string', 'format' => 'uuid'], 'revision' => ['type' => 'string', 'minLength' => 64, 'maxLength' => 64], 'sequenceUuid' => ['type' => 'string', 'format' => 'uuid'], 'mediaUuid' => ['type' => 'string', 'format' => 'uuid']], 'required' => ['uuid', 'revision', 'sequenceUuid', 'mediaUuid'], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'remove_session_element',
                'description' => 'After separate explicit confirmation, remove one element from a draft session using its current revision. The source catalog and files remain unchanged.',
                'inputSchema' => ['type' => 'object', 'properties' => ['uuid' => ['type' => 'string', 'format' => 'uuid'], 'revision' => ['type' => 'string', 'minLength' => 64, 'maxLength' => 64], 'sequenceUuid' => ['type' => 'string', 'format' => 'uuid']], 'required' => ['uuid', 'revision', 'sequenceUuid'], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'reorder_session_elements',
                'description' => 'After explicit confirmation, reorder all elements of a draft session using its current revision and every element UUID exactly once.',
                'inputSchema' => ['type' => 'object', 'properties' => ['uuid' => ['type' => 'string', 'format' => 'uuid'], 'revision' => ['type' => 'string', 'minLength' => 64, 'maxLength' => 64], 'sequenceUuids' => ['type' => 'array', 'maxItems' => 100, 'items' => ['type' => 'string', 'format' => 'uuid']]], 'required' => ['uuid', 'revision', 'sequenceUuids'], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'copy_session_element',
                'description' => 'After explicit confirmation, copy an existing session element into a draft. Read both sessions first and use the target revision. The source remains unchanged.',
                'inputSchema' => ['type' => 'object', 'properties' => ['uuid' => ['type' => 'string', 'format' => 'uuid'], 'revision' => ['type' => 'string', 'minLength' => 64, 'maxLength' => 64], 'sourceSessionUuid' => ['type' => 'string', 'format' => 'uuid'], 'sourceSequenceUuid' => ['type' => 'string', 'format' => 'uuid'], 'sourceRevision' => ['type' => 'string', 'minLength' => 64, 'maxLength' => 64]], 'required' => ['uuid', 'revision', 'sourceSessionUuid', 'sourceSequenceUuid', 'sourceRevision'], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'add_session_repertoire_element',
                'description' => 'After explicit confirmation, append an existing active repertoire item to a draft session using its current revision.',
                'inputSchema' => ['type' => 'object', 'properties' => ['uuid' => ['type' => 'string', 'format' => 'uuid'], 'revision' => ['type' => 'string', 'minLength' => 64, 'maxLength' => 64], 'repertoireUuid' => ['type' => 'string', 'format' => 'uuid']], 'required' => ['uuid', 'revision', 'repertoireUuid'], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'add_session_free_element',
                'description' => 'After explicit confirmation, append a free element to a draft session using its current revision. This does not modify the reusable catalog.',
                'inputSchema' => ['type' => 'object', 'properties' => ['uuid' => ['type' => 'string', 'format' => 'uuid'], 'revision' => ['type' => 'string', 'minLength' => 64, 'maxLength' => 64], 'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255], 'type' => ['enum' => ['warmup', 'nursery_rhyme', 'fingerplay', 'soundtrack', 'manipulation', 'movement', 'closing', 'free']], 'body' => ['type' => 'string', 'maxLength' => 20000], 'lyrics' => ['type' => ['string', 'null'], 'maxLength' => 20000], 'gestures' => ['type' => ['string', 'null'], 'maxLength' => 20000], 'role' => ['type' => ['string', 'null'], 'maxLength' => 255]], 'required' => ['uuid', 'revision', 'title', 'type', 'body'], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'create_session_draft',
                'description' => 'After explicit user confirmation, create an unpublished session without establishments, optionally in an existing family. Reuse requestId for retries.',
                'inputSchema' => ['type' => 'object', 'properties' => ['requestId' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 128], 'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255], 'date' => ['type' => 'string', 'format' => 'date'], 'familyUuid' => ['type' => 'string', 'format' => 'uuid']], 'required' => ['requestId', 'title', 'date'], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false, 'idempotentHint' => true],
            ],
            [
                'name' => 'update_session_content',
                'description' => 'After explicit confirmation, update selected notes or replace the themes, instruments or recommendations of a draft session using its revision. Omitted fields remain unchanged. Establishments and publication cannot be changed.',
                'inputSchema' => ['type' => 'object', 'properties' => ['uuid' => ['type' => 'string', 'format' => 'uuid'], 'revision' => ['type' => 'string', 'minLength' => 64, 'maxLength' => 64], 'changes' => ['type' => 'object', 'properties' => ['generalNotes' => ['type' => ['string', 'null'], 'maxLength' => 20000], 'materialSummary' => ['type' => ['string', 'null'], 'maxLength' => 20000], 'furtherExploration' => ['type' => ['string', 'null'], 'maxLength' => 20000], 'themeUuids' => ['type' => 'array', 'maxItems' => 50, 'items' => ['type' => 'string', 'format' => 'uuid']], 'instrumentUuids' => ['type' => 'array', 'maxItems' => 50, 'items' => ['type' => 'string', 'format' => 'uuid']], 'recommendationUuids' => ['type' => 'array', 'maxItems' => 50, 'items' => ['type' => 'string', 'format' => 'uuid']]], 'additionalProperties' => false]], 'required' => ['uuid', 'revision', 'changes'], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'update_session_draft',
                'description' => 'After explicit user confirmation, update title and date of an unpublished session. Read the exact session first and supply its revision. Never changes establishments or publishes.',
                'inputSchema' => ['type' => 'object', 'properties' => ['uuid' => ['type' => 'string', 'format' => 'uuid'], 'revision' => ['type' => 'string', 'minLength' => 64, 'maxLength' => 64], 'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255], 'date' => ['type' => 'string', 'format' => 'date']], 'required' => ['uuid', 'revision', 'title', 'date'], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false],
            ],
            ...$this->scheduleDefinitions(),
            ...$this->quoteDefinitions(),
            ['name' => 'record_project_invoice_sent', 'description' => 'After separate explicit user confirmation, record a sent invoice and close its monthly preparation reminder. Does not send an invoice or track payment.', 'inputSchema' => ['type' => 'object', 'properties' => ['projectId' => ['type' => 'integer', 'minimum' => 1], 'reference' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 64], 'amount' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 32], 'description' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255], 'sentOn' => ['type' => 'string', 'format' => 'date'], 'serviceMonth' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}$']], 'required' => ['projectId', 'reference', 'amount', 'description', 'sentOn', 'serviceMonth'], 'additionalProperties' => false], 'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false]],
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function call(string $name, array $arguments): array
    {
        if ($this->sessionWriteEnabled && in_array($name, ['create_session_draft', 'create_session_family', 'create_session_file_media'], true)) {
            if (null === $this->sessionWriteCoordinator || !isset($arguments['requestId']) || !is_string($arguments['requestId']) || '' === trim($arguments['requestId']) || 128 < strlen($arguments['requestId'])) {
                return $this->error('Invalid creation request or session write locking unavailable.');
            }
            $arguments['requestId'] = trim($arguments['requestId']);
            try {
                return $this->sessionWriteCoordinator->executeCreation($name, $arguments['requestId'], fn (): array => $this->callUnlocked($name, $arguments));
            } catch (Throwable) {
                return $this->error('Unable to lock the creation request.');
            }
        }
        $sessionMutations = ['update_session_draft', 'update_session_content', 'assign_session_family', 'add_session_free_element', 'add_session_repertoire_element', 'update_session_element', 'copy_session_element', 'remove_session_element', 'reorder_session_elements', 'attach_session_element_media', 'attach_session_element_instrument'];
        if ($this->sessionWriteEnabled && (in_array($name, $sessionMutations, true) || 'update_session_family' === $name)) {
            if (null === $this->sessionWriteCoordinator) {
                return $this->error('Session write locking is unavailable.');
            }
            if (!isset($arguments['uuid']) || !is_string($arguments['uuid'])) {
                return $this->error('Invalid UUID.');
            }
            $familyUuid = 'update_session_family' === $name ? $arguments['uuid'] : null;
            $sessionUuids = null === $familyUuid ? [$arguments['uuid']] : [];
            if ('copy_session_element' === $name) {
                if (!isset($arguments['sourceSessionUuid']) || !is_string($arguments['sourceSessionUuid'])) {
                    return $this->error('Invalid source UUID.');
                }
                $sessionUuids[] = $arguments['sourceSessionUuid'];
            }
            try {
                return $this->sessionWriteCoordinator->execute($sessionUuids, $familyUuid, fn (): array => $this->callUnlocked($name, $arguments));
            } catch (InvalidArgumentException $exception) {
                return $this->error($exception->getMessage());
            } catch (Throwable) {
                return $this->error('Unable to lock the record.');
            }
        }

        return $this->callUnlocked($name, $arguments);
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function callUnlocked(string $name, array $arguments): array
    {
        if ('record_project_invoice_sent' === $name) {
            if (!$this->invoiceWriteEnabled || null === $this->projectInvoiceManager) {
                return $this->error('Invoice writes are disabled.');
            }
            try {
                $required = ['projectId', 'reference', 'amount', 'description', 'sentOn', 'serviceMonth'];
                if ([] !== array_diff(array_keys($arguments), $required) || [] !== array_diff($required, array_keys($arguments))) {
                    throw new InvalidToolArguments('Invalid invoice arguments.');
                }
                $result = $this->projectInvoiceManager->record($arguments);

                return ['content' => [['type' => 'text', 'text' => json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]], 'isError' => false];
            } catch (DomainException|InvalidToolArguments $exception) {
                return $this->error($exception->getMessage());
            } catch (Throwable) {
                return $this->error('The invoice operation failed.');
            }
        }
        if ('send_personal_notification' === $name) {
            if (!$this->personalNotificationEnabled || null === $this->personalNotificationSender) {
                return $this->error('Personal notifications are disabled.');
            }
            try {
                $result = $this->personalNotificationSender->send($arguments);

                return ['content' => [['type' => 'text', 'text' => json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]], 'isError' => 'accepted' !== $result['status']];
            } catch (InvalidArgumentException $exception) {
                return $this->error($exception->getMessage());
            } catch (Throwable) {
                return $this->error('Personal notification unavailable; retry only with the same requestId.');
            }
        }
        if (in_array($name, ['create_session_family', 'update_session_family'], true)) {
            if (!$this->sessionWriteEnabled || null === $this->mcpSessionWriter) {
                return $this->error('Session writes are disabled.');
            }
            try {
                $allowed = 'create_session_family' === $name ? ['requestId', 'name', 'themeUuids'] : ['uuid', 'revision', 'name', 'themeUuids'];
                if ([] !== array_diff(array_keys($arguments), $allowed) || !isset($arguments['themeUuids']) || !is_array($arguments['themeUuids']) || !array_is_list($arguments['themeUuids'])) {
                    throw new InvalidToolArguments('Invalid family arguments.');
                }
                foreach ($arguments['themeUuids'] as $uuid) {
                    if (!is_string($uuid)) {
                        throw new InvalidToolArguments('Invalid theme UUID.');
                    }
                }
                $familyName = $this->text($arguments, 'name', 255);
                if ('create_session_family' === $name) {
                    $family = $this->mcpSessionWriter->createFamily($this->text($arguments, 'requestId', 128), $familyName, $arguments['themeUuids']);
                    $result = ['uuid' => $family->uuid->toRfc4122()];
                } else {
                    $this->mcpSessionWriter->updateFamily($this->text($arguments, 'uuid', 36), $familyName, $arguments['themeUuids'], $this->text($arguments, 'revision', 64));
                    $result = ['updated' => true];
                }
                $json = json_encode($result, JSON_THROW_ON_ERROR);

                return ['content' => [['type' => 'text', 'text' => $json]], 'isError' => false];
            } catch (InvalidArgumentException $exception) {
                return $this->error($exception->getMessage());
            } catch (Throwable) {
                return $this->error('Family operation failed.');
            }
        }
        if ('assign_session_family' === $name) {
            if (!$this->sessionWriteEnabled || null === $this->mcpSessionWriter) {
                return $this->error('Session writes are disabled.');
            }
            try {
                if ([] !== array_diff(array_keys($arguments), ['uuid', 'revision', 'familyUuid']) || !array_key_exists('familyUuid', $arguments) || (null !== $arguments['familyUuid'] && !is_string($arguments['familyUuid']))) {
                    throw new InvalidToolArguments('Invalid family assignment.');
                }
                $this->mcpSessionWriter->assignFamily($this->text($arguments, 'uuid', 36), $arguments['familyUuid'], $this->text($arguments, 'revision', 64));

                return ['content' => [['type' => 'text', 'text' => '{"updated":true}']], 'isError' => false];
            } catch (InvalidArgumentException $exception) {
                return $this->error($exception->getMessage());
            } catch (Throwable) {
                return $this->error('Family assignment failed.');
            }
        }
        if ('update_session_element' === $name) {
            if (!$this->sessionWriteEnabled || null === $this->mcpSessionWriter) {
                return $this->error('Session writes are disabled.');
            }
            try {
                if ([] !== array_diff(array_keys($arguments), ['uuid', 'revision', 'sequenceUuid', 'changes']) || !isset($arguments['changes']) || !is_array($arguments['changes']) || array_is_list($arguments['changes'])) {
                    throw new InvalidToolArguments('Invalid element changes.');
                }
                $this->mcpSessionWriter->updateElement($this->text($arguments, 'uuid', 36), $this->text($arguments, 'revision', 64), $this->text($arguments, 'sequenceUuid', 36), $arguments['changes']);

                return ['content' => [['type' => 'text', 'text' => '{"updated":true}']], 'isError' => false];
            } catch (InvalidArgumentException $exception) {
                return $this->error($exception->getMessage());
            } catch (Throwable) {
                return $this->error('Element update failed.');
            }
        }
        if ('create_session_file_media' === $name) {
            if (!$this->sessionWriteEnabled || null === $this->mcpSessionWriter) {
                return $this->error('Session writes are disabled.');
            }
            try {
                if ([] !== array_diff(array_keys($arguments), ['requestId', 'title', 'type', 'filename', 'base64'])) {
                    throw new InvalidToolArguments('Invalid file arguments.');
                }
                $media = $this->mcpSessionWriter->createFileMedia($this->text($arguments, 'requestId', 128), $this->text($arguments, 'title', 255), $this->text($arguments, 'type', 32), $this->text($arguments, 'filename', 255), $this->text($arguments, 'base64', 6990508));
                $json = json_encode(['uuid' => $media->getUuid()->toRfc4122()], JSON_THROW_ON_ERROR);

                return ['content' => [['type' => 'text', 'text' => $json]], 'isError' => false];
            } catch (InvalidArgumentException $exception) {
                return $this->error($exception->getMessage());
            } catch (Throwable) {
                return $this->error('File creation failed; search for the existing result before retrying.');
            }
        }
        if ('attach_session_element_instrument' === $name) {
            if (!$this->sessionWriteEnabled || null === $this->mcpSessionWriter) {
                return $this->error('Session writes are disabled.');
            }
            try {
                if ([] !== array_diff(array_keys($arguments), ['uuid', 'revision', 'sequenceUuid', 'instrumentUuid'])) {
                    throw new InvalidToolArguments('Invalid instrument arguments.');
                }
                $this->mcpSessionWriter->attachInstrument($this->text($arguments, 'uuid', 36), $this->text($arguments, 'revision', 64), $this->text($arguments, 'sequenceUuid', 36), $this->text($arguments, 'instrumentUuid', 36));

                return ['content' => [['type' => 'text', 'text' => '{"updated":true}']], 'isError' => false];
            } catch (InvalidArgumentException $exception) {
                return $this->error($exception->getMessage());
            } catch (Throwable) {
                return $this->error('Instrument attachment failed.');
            }
        }
        if ('attach_session_element_media' === $name) {
            if (!$this->sessionWriteEnabled || null === $this->mcpSessionWriter) {
                return $this->error('Session writes are disabled.');
            }
            try {
                if ([] !== array_diff(array_keys($arguments), ['uuid', 'revision', 'sequenceUuid', 'mediaUuid'])) {
                    throw new InvalidToolArguments('Invalid media arguments.');
                }
                $this->mcpSessionWriter->attachMedia($this->text($arguments, 'uuid', 36), $this->text($arguments, 'revision', 64), $this->text($arguments, 'sequenceUuid', 36), $this->text($arguments, 'mediaUuid', 36));

                return ['content' => [['type' => 'text', 'text' => '{"updated":true}']], 'isError' => false];
            } catch (InvalidArgumentException $exception) {
                return $this->error($exception->getMessage());
            } catch (Throwable) {
                return $this->error('Media attachment failed.');
            }
        }
        if ('remove_session_element' === $name) {
            if (!$this->sessionWriteEnabled || null === $this->mcpSessionWriter) {
                return $this->error('Session writes are disabled.');
            }
            try {
                if ([] !== array_diff(array_keys($arguments), ['uuid', 'revision', 'sequenceUuid'])) {
                    throw new InvalidToolArguments('Invalid element arguments.');
                }
                $this->mcpSessionWriter->removeElement($this->text($arguments, 'uuid', 36), $this->text($arguments, 'revision', 64), $this->text($arguments, 'sequenceUuid', 36));

                return ['content' => [['type' => 'text', 'text' => '{"updated":true}']], 'isError' => false];
            } catch (InvalidArgumentException $exception) {
                return $this->error($exception->getMessage());
            } catch (Throwable) {
                return $this->error('Element removal failed.');
            }
        }
        if ('reorder_session_elements' === $name) {
            if (!$this->sessionWriteEnabled || null === $this->mcpSessionWriter) {
                return $this->error('Session writes are disabled.');
            }
            try {
                if ([] !== array_diff(array_keys($arguments), ['uuid', 'revision', 'sequenceUuids']) || !isset($arguments['sequenceUuids']) || !is_array($arguments['sequenceUuids']) || !array_is_list($arguments['sequenceUuids'])) {
                    throw new InvalidToolArguments('Invalid element order.');
                }
                foreach ($arguments['sequenceUuids'] as $elementUuid) {
                    if (!is_string($elementUuid)) {
                        throw new InvalidToolArguments('Invalid element UUID.');
                    }
                }
                $this->mcpSessionWriter->reorderElements($this->text($arguments, 'uuid', 36), $this->text($arguments, 'revision', 64), $arguments['sequenceUuids']);

                return ['content' => [['type' => 'text', 'text' => '{"updated":true}']], 'isError' => false];
            } catch (InvalidArgumentException $exception) {
                return $this->error($exception->getMessage());
            } catch (Throwable) {
                return $this->error('Element reorder failed.');
            }
        }
        if ('copy_session_element' === $name) {
            if (!$this->sessionWriteEnabled || null === $this->mcpSessionWriter) {
                return $this->error('Session writes are disabled.');
            }
            try {
                if ([] !== array_diff(array_keys($arguments), ['uuid', 'revision', 'sourceSessionUuid', 'sourceSequenceUuid', 'sourceRevision'])) {
                    throw new InvalidToolArguments('Invalid copy arguments.');
                }
                $sequence = $this->mcpSessionWriter->copyElement($this->text($arguments, 'uuid', 36), $this->text($arguments, 'revision', 64), $this->text($arguments, 'sourceSessionUuid', 36), $this->text($arguments, 'sourceSequenceUuid', 36), $this->text($arguments, 'sourceRevision', 64));
                $json = json_encode(['uuid' => $sequence->uuid->toRfc4122()], JSON_THROW_ON_ERROR);

                return ['content' => [['type' => 'text', 'text' => $json]], 'isError' => false];
            } catch (InvalidArgumentException $exception) {
                return $this->error($exception->getMessage());
            } catch (Throwable) {
                return $this->error('Element copy failed; reread the session before retrying.');
            }
        }
        if ('add_session_repertoire_element' === $name) {
            if (!$this->sessionWriteEnabled || null === $this->mcpSessionWriter) {
                return $this->error('Session writes are disabled.');
            }
            try {
                if ([] !== array_diff(array_keys($arguments), ['uuid', 'revision', 'repertoireUuid'])) {
                    throw new InvalidToolArguments('Invalid repertoire arguments.');
                }
                $sequence = $this->mcpSessionWriter->addRepertoireElement($this->text($arguments, 'uuid', 36), $this->text($arguments, 'revision', 64), $this->text($arguments, 'repertoireUuid', 36));
                $json = json_encode(['uuid' => $sequence->uuid->toRfc4122()], JSON_THROW_ON_ERROR);

                return ['content' => [['type' => 'text', 'text' => $json]], 'isError' => false];
            } catch (InvalidArgumentException $exception) {
                return $this->error($exception->getMessage());
            } catch (Throwable) {
                return $this->error('Repertoire attachment failed; reread the session before retrying.');
            }
        }
        if ('add_session_free_element' === $name) {
            if (!$this->sessionWriteEnabled || null === $this->mcpSessionWriter) {
                return $this->error('Session writes are disabled.');
            }
            try {
                if ([] !== array_diff(array_keys($arguments), ['uuid', 'revision', 'title', 'type', 'body', 'lyrics', 'gestures', 'role']) || !array_key_exists('body', $arguments) || !is_string($arguments['body'])) {
                    throw new InvalidToolArguments('Invalid element arguments.');
                }
                foreach (['lyrics', 'gestures', 'role'] as $key) {
                    if (isset($arguments[$key]) && !is_string($arguments[$key])) {
                        throw new InvalidToolArguments('Invalid element text.');
                    }
                }
                $sequence = $this->mcpSessionWriter->addFreeElement($this->text($arguments, 'uuid', 36), $this->text($arguments, 'revision', 64), $this->text($arguments, 'title', 255), $this->text($arguments, 'type', 32), $arguments['body'], $arguments['lyrics'] ?? null, $arguments['gestures'] ?? null, $arguments['role'] ?? null);
                $json = json_encode(['uuid' => $sequence->uuid->toRfc4122()], JSON_THROW_ON_ERROR);

                return ['content' => [['type' => 'text', 'text' => $json]], 'isError' => false];
            } catch (InvalidArgumentException $exception) {
                return $this->error($exception->getMessage());
            } catch (Throwable) {
                return $this->error('Element creation failed; reread the session before retrying.');
            }
        }
        if ('create_session_draft' === $name) {
            if (!$this->sessionWriteEnabled || null === $this->mcpSessionWriter) {
                return $this->error('Session writes are disabled.');
            }
            try {
                if ([] !== array_diff(array_keys($arguments), ['requestId', 'title', 'date', 'familyUuid'])) {
                    throw new InvalidToolArguments('Unexpected session argument.');
                }
                $familyUuid = array_key_exists('familyUuid', $arguments) ? $this->text($arguments, 'familyUuid', 36) : null;
                $session = $this->mcpSessionWriter->createSession($this->text($arguments, 'requestId', 128), $this->text($arguments, 'title', 255), $this->text($arguments, 'date', 10), $familyUuid);
                $json = json_encode(['uuid' => $session->getUuid()->toRfc4122(), 'published' => $session->isPublished()], JSON_THROW_ON_ERROR);

                return ['content' => [['type' => 'text', 'text' => $json]], 'isError' => false];
            } catch (InvalidArgumentException $exception) {
                return $this->error($exception->getMessage());
            } catch (Throwable) {
                return $this->error('Session creation failed; retry with the same requestId.');
            }
        }
        if ('update_session_content' === $name) {
            if (!$this->sessionWriteEnabled || null === $this->mcpSessionWriter) {
                return $this->error('Session writes are disabled.');
            }
            try {
                if ([] !== array_diff(array_keys($arguments), ['uuid', 'revision', 'changes']) || !isset($arguments['changes']) || !is_array($arguments['changes']) || array_is_list($arguments['changes'])) {
                    throw new InvalidToolArguments('Invalid session changes.');
                }
                $this->mcpSessionWriter->updateSessionContent($this->text($arguments, 'uuid', 36), $this->text($arguments, 'revision', 64), $arguments['changes']);

                return ['content' => [['type' => 'text', 'text' => '{"updated":true}']], 'isError' => false];
            } catch (InvalidArgumentException $exception) {
                return $this->error($exception->getMessage());
            } catch (Throwable) {
                return $this->error('Session update failed.');
            }
        }
        if ('update_session_draft' === $name) {
            if (!$this->sessionWriteEnabled || null === $this->mcpSessionWriter) {
                return $this->error('Session writes are disabled.');
            }
            try {
                if ([] !== array_diff(array_keys($arguments), ['uuid', 'revision', 'title', 'date'])) {
                    throw new InvalidToolArguments('Unexpected session argument.');
                }
                $this->mcpSessionWriter->updateSession($this->text($arguments, 'uuid', 36), $this->text($arguments, 'title', 255), $this->text($arguments, 'date', 10), $this->text($arguments, 'revision', 64));

                return ['content' => [['type' => 'text', 'text' => '{"updated":true}']], 'isError' => false];
            } catch (InvalidArgumentException $exception) {
                return $this->error($exception->getMessage());
            } catch (Throwable) {
                return $this->error('Session update failed.');
            }
        }
        if ('save_mail_draft' === $name) {
            return $this->callDraft($arguments);
        }
        if ('update_mail_draft' === $name) {
            return $this->callDraftUpdate($arguments);
        }
        if ('create_mail_draft' === $name) {
            return $this->callStandaloneDraft($arguments);
        }
        if ('update_standalone_mail_draft' === $name) {
            return $this->callStandaloneDraftUpdate($arguments);
        }
        if (in_array($name, ['create_mailing_draft', 'update_mailing_draft'], true)) {
            return $this->callMailingDraft($name, $arguments);
        }
        if (in_array($name, ['create_mailing_recommendation', 'update_mailing_recommendation', 'set_mailing_catalog_recommendation_image', 'add_catalog_recommendation_to_mailing', 'remove_mailing_recommendation'], true)) {
            return $this->callMailingRecommendation($name, $arguments);
        }
        if ('create_project_note' === $name) {
            return $this->callProjectNote($arguments);
        }
        if (in_array($name, ['create_repertoire_item', 'update_repertoire_item', 'create_instrument', 'update_instrument', 'create_media_resource', 'update_media_resource', 'create_session_recommendation', 'update_session_recommendation', 'set_catalog_recommendation_image'], true)) {
            return $this->callSessionCatalog($name, $arguments);
        }
        if (in_array($name, ['create_project_task', 'update_project_task', 'complete_project_task', 'create_project_appointment', 'update_project_appointment', 'cancel_project_appointment', 'set_project_appointment_summary'], true)) {
            return $this->callSchedule($name, $arguments);
        }
        if (in_array($name, ['record_project_quote_sent', 'mark_project_quote_signed', 'mark_project_quote_refused'], true)) {
            return $this->callQuote($name, $arguments);
        }
        if (!$this->writeEnabled) {
            return $this->error('Commercial writes are disabled.');
        }

        try {
            $allowed = match ($name) {
                'record_mail_summary' => ['projectId', 'mailReference', 'summary'],
                'create_project_reminder' => ['projectId', 'mailReference', 'title', 'dueOn', 'dueTime'],
                default => throw new InvalidToolArguments('Unknown write tool.'),
            };
            if ([] !== array_diff(array_keys($arguments), $allowed)) {
                throw new InvalidToolArguments('Unexpected argument.');
            }
            $projectId = $arguments['projectId'] ?? null;
            if (!is_int($projectId) || 1 > $projectId) {
                throw new InvalidToolArguments('Invalid project ID.');
            }
            $reference = $this->text($arguments, 'mailReference', 1024);
            $summary = 'record_mail_summary' === $name ? $this->text($arguments, 'summary', 10000) : null;
            $title = 'create_project_reminder' === $name ? $this->text($arguments, 'title', 255) : null;
            $dueOn = 'create_project_reminder' === $name ? $this->date($arguments) : null;
            $dueTime = $this->optionalDueTime($arguments);
            $source = $this->mailReader->source($reference);
            $result = 'record_mail_summary' === $name
                ? $this->projectFollowupWriter->recordSummary($projectId, $source, $summary)
                : $this->projectFollowupWriter->createReminder($projectId, $source, $title, $dueOn, $dueTime);
            $json = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return ['content' => [['type' => 'text', 'text' => $json]], 'isError' => false];
        } catch (InvalidToolArguments $exception) {
            return $this->error($exception->getMessage());
        } catch (JsonException) {
            return $this->error('The write operation returned invalid data.');
        } catch (Throwable) {
            return $this->error('The write operation failed.');
        }
    }

    /** @param array<string, mixed> $arguments
     * @return list<array<string, mixed>>
     */
    private function attachmentList(array $arguments): array
    {
        $attachments = array_key_exists('attachments', $arguments) ? $arguments['attachments'] : [];
        if (!is_array($attachments) || !array_is_list($attachments) || MailDraftAttachment::MAX_COUNT < count($attachments)) {
            throw new InvalidToolArguments('Invalid attachment list.');
        }
        foreach ($attachments as $attachment) {
            if (!is_array($attachment)) {
                throw new InvalidToolArguments('Invalid attachment.');
            }
        }

        return $attachments;
    }

    /** @return array<string, mixed> */
    private function attachmentSchema(): array
    {
        return ['type' => 'array', 'maxItems' => 10, 'items' => [
            'type' => 'object',
            'properties' => [
                'filename' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                'mimeType' => ['type' => 'string', 'maxLength' => 127],
                'base64' => ['type' => 'string', 'maxLength' => 6990508],
            ],
            'required' => ['filename', 'mimeType', 'base64'], 'additionalProperties' => false,
        ]];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function callProjectNote(array $arguments): array
    {
        if (!$this->writeEnabled || null === $this->projectNoteWriter) {
            return $this->error('Project note writes are disabled.');
        }

        try {
            if ([] !== array_diff(array_keys($arguments), ['projectId', 'requestId', 'content', 'occurredOn'])) {
                throw new InvalidToolArguments('Unexpected argument.');
            }
            $projectId = $arguments['projectId'] ?? null;
            if (!is_int($projectId) || 1 > $projectId) {
                throw new InvalidToolArguments('Invalid project ID.');
            }
            $requestId = $this->text($arguments, 'requestId', 100);
            $content = $this->text($arguments, 'content', 10000);
            $occurredOn = null;
            if (array_key_exists('occurredOn', $arguments)) {
                $rawDate = $arguments['occurredOn'];
                if (!is_string($rawDate) || 1 !== preg_match('/^\d{4}-\d{2}-\d{2}$/D', $rawDate)) {
                    throw new InvalidToolArguments('Invalid note date.');
                }
                $occurredOn = DateTimeImmutable::createFromFormat('!Y-m-d', $rawDate);
                if (false === $occurredOn || $occurredOn->format('Y-m-d') !== $rawDate) {
                    throw new InvalidToolArguments('Invalid note date.');
                }
            }
            $result = $this->projectNoteWriter->create($projectId, $requestId, $content, $occurredOn);
            $json = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return ['content' => [['type' => 'text', 'text' => $json]], 'isError' => false];
        } catch (InvalidArgumentException $exception) {
            return $this->error($exception->getMessage());
        } catch (Throwable) {
            return $this->error('Project note creation failed.');
        }
    }

    /** @return list<array<string, mixed>> */
    private function sessionCatalogDefinitions(): array
    {
        $text = static fn (int $max): array => ['type' => 'string', 'maxLength' => $max];
        $optional = static fn (int $max): array => ['type' => ['string', 'null'], 'maxLength' => $max];
        $uuidList = ['type' => 'array', 'maxItems' => 50, 'items' => ['type' => 'string', 'format' => 'uuid']];
        $active = ['type' => 'boolean'];
        $fields = [
            'repertoire_item' => [
                'type' => ['enum' => ['nursery_rhyme', 'fingerplay']], 'title' => $text(255),
                'source' => $optional(255), 'body' => $text(20000),
                'contentBlocks' => ['type' => 'array', 'maxItems' => 50, 'items' => ['type' => 'object', 'properties' => ['kind' => ['enum' => ['line', 'break', 'section']], 'text' => $optional(10000), 'gesture' => $optional(10000)], 'required' => ['kind'], 'additionalProperties' => false]],
                'generalInstructions' => $optional(20000),
                'linkedMediaUuids' => $uuidList, 'themeUuids' => $uuidList, 'active' => $active,
            ],
            'instrument' => [
                'name' => $text(255), 'tuning' => $optional(255), 'quantity' => ['type' => ['integer', 'null'], 'minimum' => 0],
                'notes' => $optional(20000), 'tagUuids' => $uuidList, 'active' => $active,
            ],
            'media_resource' => [
                'type' => ['enum' => ['soundtrack', 'video', 'link']], 'title' => $text(255),
                'primaryUrl' => $text(2048), 'source' => $optional(255), 'description' => $optional(20000),
                'imageUrl' => $optional(2048),
                'themeUuids' => $uuidList, 'active' => $active,
            ],
            'session_recommendation' => [
                'title' => $text(255), 'text' => $text(20000), 'notes' => $optional(20000),
                'primaryUrl' => $optional(2048), 'secondaryUrl' => $optional(2048),
                'clearImage' => $active, 'active' => $active,
            ],
        ];
        $required = [
            'repertoire_item' => ['type', 'title', 'body'],
            'instrument' => ['name'],
            'media_resource' => ['type', 'title', 'primaryUrl'],
            'session_recommendation' => ['title', 'text'],
        ];
        $write = ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false];
        $definitions = [];
        foreach ($fields as $kind => $properties) {
            if ('session_recommendation' === $kind) {
                unset($properties['clearImage']);
            }
            $definitions[] = [
                'name' => "create_{$kind}",
                'description' => "After explicit user confirmation, create one reusable {$kind} catalog item. Search first to avoid duplicates. Images and files use separate upload tools; this does not edit a session or mailing.",
                'inputSchema' => ['type' => 'object', 'properties' => $properties, 'required' => $required[$kind], 'additionalProperties' => false],
                'annotations' => $write,
            ];
            $updateProperties = $fields[$kind];
            $definitions[] = [
                'name' => "update_{$kind}",
                'description' => "After separate explicit confirmation, update one reusable {$kind} item by exact UUID and revision from get_catalog_item. Omitted fields stay unchanged. This does not edit a session or mailing.",
                'inputSchema' => ['type' => 'object', 'properties' => ['uuid' => ['type' => 'string', 'format' => 'uuid'], 'revision' => ['type' => 'string', 'minLength' => 64, 'maxLength' => 64], ...$updateProperties], 'required' => ['uuid', 'revision'], 'additionalProperties' => false],
                'annotations' => $write,
            ];
        }
        $definitions[] = [
            'name' => 'set_catalog_recommendation_image',
            'description' => 'After separate explicit confirmation, attach actual JPEG, PNG or WebP image bytes to one existing session recommendation by exact UUID and current revision. Supply strict Base64 with at most 5 MB decoded; no remote image URL is accepted.',
            'inputSchema' => ['type' => 'object', 'properties' => ['uuid' => ['type' => 'string', 'format' => 'uuid'], 'revision' => ['type' => 'string', 'minLength' => 64, 'maxLength' => 64], 'data' => ['type' => 'string', 'maxLength' => 6990508], 'filename' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255]], 'required' => ['uuid', 'revision', 'data', 'filename'], 'additionalProperties' => false],
            'annotations' => $write,
        ];

        return $definitions;
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function callSessionCatalog(string $name, array $arguments): array
    {
        if (!$this->catalogWriteEnabled || null === $this->mcpSessionCatalog) {
            return $this->error('Catalog writes are disabled.');
        }
        try {
            $definition = null;
            foreach ($this->sessionCatalogDefinitions() as $candidate) {
                if ($candidate['name'] === $name) {
                    $definition = $candidate;
                    break;
                }
            }
            if (null === $definition || [] !== array_diff(array_keys($arguments), array_keys($definition['inputSchema']['properties']))) {
                throw new InvalidToolArguments('Unexpected catalog argument.');
            }
            foreach ($definition['inputSchema']['required'] as $required) {
                if (!array_key_exists($required, $arguments)) {
                    throw new InvalidToolArguments("Missing {$required}.");
                }
            }
            if ('set_catalog_recommendation_image' === $name) {
                $result = $this->mcpSessionCatalog->setRecommendationImage($this->text($arguments, 'uuid', 36), $this->text($arguments, 'revision', 64), $this->imageData($arguments), $this->text($arguments, 'filename', 255));
            } else {
                $category = match (true) {
                    str_ends_with($name, 'repertoire_item') => 'repertoire',
                    str_ends_with($name, 'instrument') => 'instrument',
                    str_ends_with($name, 'media_resource') => 'media',
                    str_ends_with($name, 'session_recommendation') => 'recommendation',
                    default => throw new InvalidToolArguments('Unknown catalog operation.'),
                };
                $result = str_starts_with($name, 'create_')
                    ? $this->mcpSessionCatalog->create($category, $arguments)
                    : $this->mcpSessionCatalog->update($category, $this->text($arguments, 'uuid', 36), $this->withoutKey($arguments, 'uuid'));
            }
            $json = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return ['content' => [['type' => 'text', 'text' => $json]], 'isError' => false];
        } catch (InvalidArgumentException $exception) {
            return $this->error($exception->getMessage());
        } catch (Throwable) {
            return $this->error('Catalog operation failed.');
        }
    }

    /** @return list<array<string, mixed>> */
    private function mailingRecommendationDefinitions(): array
    {
        $uuid = ['type' => 'string', 'format' => 'uuid'];
        $revision = ['type' => 'string', 'minLength' => 64, 'maxLength' => 64];
        $fields = [
            'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 110],
            'tag' => ['type' => ['string', 'null'], 'maxLength' => 40],
            'text' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 20000, 'description' => 'At most 420 visible characters. Safe inline HTML links are supported; URLs and markup do not count towards the visible limit.'],
            'url' => ['type' => ['string', 'null'], 'maxLength' => 2048],
            'linkLabel' => ['type' => ['string', 'null'], 'maxLength' => 60],
            'active' => ['type' => 'boolean'],
        ];
        $write = ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false];

        return [
            ['name' => 'create_mailing_recommendation', 'description' => 'After explicit user confirmation, create one reusable recommendation in the mailing catalog. Search the catalog first. This does not add it to a campaign.', 'inputSchema' => ['type' => 'object', 'properties' => $fields, 'required' => ['title', 'text'], 'additionalProperties' => false], 'annotations' => $write],
            ['name' => 'update_mailing_recommendation', 'description' => 'After separate explicit confirmation, update one mailing catalog recommendation by exact UUID and revision from get_mailing_recommendation. Omitted fields retain their values; already prepared mailings keep their own copies.', 'inputSchema' => ['type' => 'object', 'properties' => ['uuid' => $uuid, 'revision' => $revision, ...$fields], 'required' => ['uuid', 'revision'], 'additionalProperties' => false], 'annotations' => $write],
            ['name' => 'set_mailing_catalog_recommendation_image', 'description' => 'After separate explicit confirmation, upload actual JPEG, PNG or WebP image bytes as strict Base64 (maximum 5 MB decoded) and attach them to one exact mailing catalog recommendation. Read its current revision first. This does not alter an existing mailing copy.', 'inputSchema' => ['type' => 'object', 'properties' => ['uuid' => $uuid, 'revision' => $revision, 'data' => ['type' => 'string', 'maxLength' => 6990508], 'filename' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255]], 'required' => ['uuid', 'revision', 'data', 'filename'], 'additionalProperties' => false], 'annotations' => $write],
            ['name' => 'add_catalog_recommendation_to_mailing', 'description' => 'After separate explicit confirmation, copy one existing active mailing catalog recommendation into an editable campaign. Read the campaign revision and exact catalog UUID first. The campaign keeps a snapshot and source UUID; no email is sent.', 'inputSchema' => ['type' => 'object', 'properties' => ['campaignUuid' => $uuid, 'revision' => $revision, 'catalogUuid' => $uuid], 'required' => ['campaignUuid', 'revision', 'catalogUuid'], 'additionalProperties' => false], 'annotations' => $write],
            ['name' => 'remove_mailing_recommendation', 'description' => 'After separate explicit confirmation, detach one recommendation copy from an editable mailing campaign by its campaign recommendation UUID. The catalog source remains intact; no email is sent.', 'inputSchema' => ['type' => 'object', 'properties' => ['campaignUuid' => $uuid, 'revision' => $revision, 'recommendationUuid' => $uuid], 'required' => ['campaignUuid', 'revision', 'recommendationUuid'], 'additionalProperties' => false], 'annotations' => ['readOnlyHint' => false, 'destructiveHint' => true, 'openWorldHint' => false]],
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function callMailingRecommendation(string $name, array $arguments): array
    {
        if (!$this->mailingWriteEnabled || null === $this->mcpMailingRecommendations) {
            return $this->error('Mailing recommendation writes are disabled.');
        }

        try {
            $definition = null;
            foreach ($this->mailingRecommendationDefinitions() as $candidate) {
                if ($candidate['name'] === $name) {
                    $definition = $candidate;
                    break;
                }
            }
            if (null === $definition || [] !== array_diff(array_keys($arguments), array_keys($definition['inputSchema']['properties']))) {
                throw new InvalidToolArguments('Unexpected argument.');
            }
            foreach ($definition['inputSchema']['required'] as $required) {
                if (!array_key_exists($required, $arguments)) {
                    throw new InvalidToolArguments("Missing {$required}.");
                }
            }

            $result = match ($name) {
                'create_mailing_recommendation' => $this->mcpMailingRecommendations->create($arguments),
                'update_mailing_recommendation' => $this->mcpMailingRecommendations->update($this->text($arguments, 'uuid', 36), $this->withoutKey($arguments, 'uuid')),
                'set_mailing_catalog_recommendation_image' => $this->mcpMailingRecommendations->setImage($this->text($arguments, 'uuid', 36), $this->text($arguments, 'revision', 64), $this->imageData($arguments), $this->text($arguments, 'filename', 255)),
                'add_catalog_recommendation_to_mailing' => $this->mcpMailingRecommendations->attach($this->text($arguments, 'campaignUuid', 36), $this->text($arguments, 'revision', 64), $this->text($arguments, 'catalogUuid', 36)),
                'remove_mailing_recommendation' => $this->mcpMailingRecommendations->detach($this->text($arguments, 'campaignUuid', 36), $this->text($arguments, 'revision', 64), $this->text($arguments, 'recommendationUuid', 36)),
                default => throw new InvalidToolArguments('Unknown mailing recommendation operation.'),
            };
            $json = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return ['content' => [['type' => 'text', 'text' => $json]], 'isError' => false];
        } catch (InvalidArgumentException $exception) {
            return $this->error($exception->getMessage());
        } catch (Throwable) {
            return $this->error('Mailing recommendation operation failed.');
        }
    }

    /** @param array<string, mixed> $arguments */
    private function imageData(array $arguments): string
    {
        $data = $arguments['data'] ?? null;
        if (!is_string($data) || '' === $data || 6990508 < strlen($data)) {
            throw new InvalidToolArguments('Invalid image data.');
        }

        return $data;
    }

    /** @return list<array<string, mixed>> */
    private function quoteDefinitions(): array
    {
        $confirmation = 'After separate explicit user confirmation, ';
        $projectId = ['type' => 'integer', 'minimum' => 1];
        $quoteId = ['type' => 'integer', 'minimum' => 1];
        $revision = ['type' => 'string', 'minLength' => 64, 'maxLength' => 64];
        $date = ['type' => 'string', 'format' => 'date'];
        $annotation = ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false];

        return [
            ['name' => 'record_project_quote_sent', 'description' => $confirmation . 'record one quote sent in an exact dossier. Supply its existing filename only; this tool does not upload or replace files. A replacement relation is optional and does not change the old quote status.', 'inputSchema' => ['type' => 'object', 'properties' => ['projectId' => $projectId, 'reference' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 64], 'filename' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255], 'amount' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 32, 'description' => 'Amount in euros, for example 1250 or 1250,50.'], 'sentOn' => $date, 'replacesQuoteId' => ['type' => ['integer', 'null'], 'minimum' => 1]], 'required' => ['projectId', 'reference', 'filename', 'amount', 'sentOn'], 'additionalProperties' => false], 'annotations' => $annotation],
            ['name' => 'mark_project_quote_signed', 'description' => $confirmation . 'mark one exact quote as signed. Read it first and pass its current revision and the date the signature was received. This confirms the dossier and its linked option sessions in Google Calendar. calendarSync reports confirmed/failed session counts; failed sessions stay options and can be retried after rereading the quote.', 'inputSchema' => ['type' => 'object', 'properties' => ['projectId' => $projectId, 'quoteId' => $quoteId, 'revision' => $revision, 'occurredOn' => $date], 'required' => ['projectId', 'quoteId', 'revision', 'occurredOn'], 'additionalProperties' => false], 'annotations' => $annotation],
            ['name' => 'mark_project_quote_refused', 'description' => $confirmation . 'mark one exact quote as refused. Read it first and pass its current revision and the date the refusal was received.', 'inputSchema' => ['type' => 'object', 'properties' => ['projectId' => $projectId, 'quoteId' => $quoteId, 'revision' => $revision, 'occurredOn' => $date], 'required' => ['projectId', 'quoteId', 'revision', 'occurredOn'], 'additionalProperties' => false], 'annotations' => $annotation],
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function callQuote(string $name, array $arguments): array
    {
        if (!$this->quoteWriteEnabled || null === $this->projectQuoteManager) {
            return $this->error('Project quote writes are disabled.');
        }

        try {
            $definition = null;
            foreach ($this->quoteDefinitions() as $candidate) {
                if ($candidate['name'] === $name) {
                    $definition = $candidate;
                    break;
                }
            }
            if (null === $definition) {
                throw new InvalidToolArguments('Unknown quote operation.');
            }
            $schema = $definition['inputSchema'];
            if ([] !== array_diff(array_keys($arguments), array_keys($schema['properties']))) {
                throw new InvalidToolArguments('Unexpected argument.');
            }
            foreach ($schema['required'] as $required) {
                if (!array_key_exists($required, $arguments)) {
                    throw new InvalidToolArguments("Missing {$required}.");
                }
            }
            $result = $this->projectQuoteManager->execute($name, $arguments);
            $json = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return ['content' => [['type' => 'text', 'text' => $json]], 'isError' => false];
        } catch (DomainException|InvalidToolArguments $exception) {
            return $this->error($exception->getMessage());
        } catch (JsonException) {
            return $this->error('The quote operation returned invalid data.');
        } catch (Throwable) {
            return $this->error('The quote operation failed.');
        }
    }

    /** @return list<array<string, mixed>> */
    private function scheduleDefinitions(): array
    {
        $projectId = ['type' => 'integer', 'minimum' => 1];
        $recordId = ['type' => 'integer', 'minimum' => 1];
        $revision = ['type' => 'integer', 'minimum' => 1];
        $taskRevision = ['type' => 'string', 'minLength' => 64, 'maxLength' => 64];
        $title = ['type' => 'string', 'minLength' => 1, 'maxLength' => 255];
        $dueOn = ['type' => 'string', 'format' => 'date'];
        $dueTime = ['type' => ['string', 'null'], 'pattern' => '^([01][0-9]|2[0-3]):[0-5][0-9]$'];
        $dateTime = ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}T\\d{2}:\\d{2}$'];
        $location = ['type' => ['string', 'null'], 'maxLength' => 1000];
        $annotation = ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false];
        $confirmation = 'After a separate explicit user confirmation, ';

        return [
            ['name' => 'create_project_task', 'description' => $confirmation . 'create a dated task in an exact dossier. The optional time is indicative and does not reserve Calendar.', 'inputSchema' => ['type' => 'object', 'properties' => ['projectId' => $projectId, 'title' => $title, 'dueOn' => $dueOn, 'dueTime' => $dueTime], 'required' => ['projectId', 'title', 'dueOn'], 'additionalProperties' => false], 'annotations' => $annotation],
            ['name' => 'update_project_task', 'description' => $confirmation . 'update one task by exact dossier and task IDs. Use the revision from get_project_context; omitted dueTime retains its value.', 'inputSchema' => ['type' => 'object', 'properties' => ['projectId' => $projectId, 'taskId' => $recordId, 'revision' => $taskRevision, 'title' => $title, 'dueOn' => $dueOn, 'dueTime' => $dueTime], 'required' => ['projectId', 'taskId', 'revision', 'title', 'dueOn'], 'additionalProperties' => false], 'annotations' => $annotation],
            ['name' => 'complete_project_task', 'description' => $confirmation . 'complete one task by exact dossier and task IDs with the current revision.', 'inputSchema' => ['type' => 'object', 'properties' => ['projectId' => $projectId, 'taskId' => $recordId, 'revision' => $taskRevision, 'note' => ['type' => ['string', 'null'], 'maxLength' => 10000]], 'required' => ['projectId', 'taskId', 'revision'], 'additionalProperties' => false], 'annotations' => $annotation],
            ['name' => 'create_project_appointment', 'description' => $confirmation . 'reserve one personal Google Calendar appointment linked to an exact dossier. Supply a stable 32-character hexadecimal requestId for safe retries. No contact is invited.', 'inputSchema' => ['type' => 'object', 'properties' => ['projectId' => $projectId, 'requestId' => ['type' => 'string', 'pattern' => '^[0-9a-f]{32}$'], 'title' => $title, 'startsAt' => $dateTime, 'endsAt' => $dateTime, 'location' => $location], 'required' => ['projectId', 'requestId', 'title', 'startsAt', 'endsAt'], 'additionalProperties' => false], 'annotations' => $annotation],
            ['name' => 'update_project_appointment', 'description' => $confirmation . 'update one appointment by exact dossier and appointment IDs with the current revision from get_project_appointment. No contact is invited.', 'inputSchema' => ['type' => 'object', 'properties' => ['projectId' => $projectId, 'appointmentId' => $recordId, 'revision' => $revision, 'title' => $title, 'startsAt' => $dateTime, 'endsAt' => $dateTime, 'location' => $location], 'required' => ['projectId', 'appointmentId', 'revision', 'title', 'startsAt', 'endsAt'], 'additionalProperties' => false], 'annotations' => $annotation],
            ['name' => 'cancel_project_appointment', 'description' => $confirmation . 'remove one appointment from Google Calendar by exact IDs and revision, retaining its dossier history.', 'inputSchema' => ['type' => 'object', 'properties' => ['projectId' => $projectId, 'appointmentId' => $recordId, 'revision' => $revision], 'required' => ['projectId', 'appointmentId', 'revision'], 'additionalProperties' => false], 'annotations' => ['readOnlyHint' => false, 'destructiveHint' => true, 'openWorldHint' => false]],
            ['name' => 'set_project_appointment_summary', 'description' => $confirmation . 'set or correct the summary of one appointment by exact IDs and revision.', 'inputSchema' => ['type' => 'object', 'properties' => ['projectId' => $projectId, 'appointmentId' => $recordId, 'revision' => $revision, 'summary' => ['type' => ['string', 'null'], 'maxLength' => 10000]], 'required' => ['projectId', 'appointmentId', 'revision'], 'additionalProperties' => false], 'annotations' => $annotation],
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function callSchedule(string $name, array $arguments): array
    {
        if (!$this->projectScheduleWriteEnabled || null === $this->projectScheduleManager) {
            return $this->error('Project schedule writes are disabled.');
        }
        try {
            $definition = null;
            foreach ($this->scheduleDefinitions() as $candidate) {
                if ($candidate['name'] === $name) {
                    $definition = $candidate;
                    break;
                }
            }
            if (null === $definition) {
                throw new InvalidToolArguments('Unknown schedule operation.');
            }
            $schema = $definition['inputSchema'];
            if ([] !== array_diff(array_keys($arguments), array_keys($schema['properties']))) {
                throw new InvalidToolArguments('Unexpected argument.');
            }
            foreach ($schema['required'] as $required) {
                if (!array_key_exists($required, $arguments)) {
                    throw new InvalidToolArguments("Missing {$required}.");
                }
            }
            $result = $this->projectScheduleManager->execute($name, $arguments);
            $json = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return ['content' => [['type' => 'text', 'text' => $json]], 'isError' => false];
        } catch (GoogleCalendarConflictException) {
            return $this->error('The appointment changed; read it again before retrying.');
        } catch (DomainException|InvalidToolArguments $exception) {
            return $this->error($exception->getMessage());
        } catch (Throwable) {
            return $this->error('The project schedule operation failed.');
        }
    }

    /** @return array<string, mixed> */
    private function mailingBlocksSchema(): array
    {
        return ['type' => 'array', 'maxItems' => 20, 'description' => 'Ordered blocks. Each needs a unique stable id and kind. New non-image blocks also need nonempty visible text. Use only properties appropriate to the selected kind. Examples: {"id":"quote-1","kind":"quote","text":"<em>Listen together.</em>","attribution":"Author"}; {"id":"list-1","kind":"list","text":"First idea<br>Second idea","ordered":false}; {"id":"article-1","kind":"article","articleId":12,"text":"Our own introduction to this article.","showCover":false}.', 'items' => [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'string', 'pattern' => '^[a-zA-Z0-9-]{1,64}$'],
                'kind' => ['enum' => ['paragraph', 'image', 'split', 'quote', 'list', 'article']],
                'text' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 10000, 'description' => 'Required nonempty visible text for every new paragraph, split, quote, list or article block; omit on update to retain existing text. Plain text or rich HTML: <strong>, <em>, <br>, <a href="https://example.org">label</a>, and <span style="color:#A64D43;">text</span>. The only text colors are #A64D43, #692019 and #47664B (equivalent RGB values normalize to these colors). No other CSS, classes, font sizes, background colors or HTML images are retained. Scripts and embedded media are removed; unsupported wrappers are stripped. For lists separate items with <br> or newlines, not ul/ol/li. For article blocks write a personal introduction, not the article body. Image-only blocks forbid text.'],
                'imageBase64' => ['type' => 'string', 'maxLength' => 6990508, 'description' => 'Only for image/split blocks. Required with filename for a new image; optional on update to replace existing image bytes. Actual JPEG, PNG or WebP, strict Base64 without data: prefix, at most 5 MB decoded. Remote URLs and arbitrary server paths cannot upload an image.'],
                'filename' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                'imagePath' => ['type' => 'string', 'description' => 'Only the unchanged path already attached to this block is accepted.'],
                'imageAlt' => ['type' => 'string', 'maxLength' => 1000, 'description' => 'Only image/split: meaningful alternative text, required unless imageDecorative is true. Omit on update to retain existing value.'],
                'imageDecorative' => ['type' => 'boolean', 'description' => 'Only image/split; defaults to false. Set true only when the image conveys no information and can be ignored by screen readers.'],
                'imageSide' => ['enum' => ['left', 'right'], 'description' => 'Required for a new split block: place the image to the left or right of its rich text.'],
                'attribution' => ['type' => ['string', 'null'], 'maxLength' => 255, 'description' => 'Only quote: optional plain-text author/source displayed separately from the quotation. Null clears it; omission preserves it on update.'],
                'ordered' => ['type' => 'boolean', 'description' => 'Only list: true for a numbered list, false for bullets (default). One item per text line or <br>. Omission preserves it on update.'],
                'articleId' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Only article: required on creation. Use search_articles with state=published to find the exact ID; drafts and withdrawn articles cannot be attached. Server resolves the article title, public link and optional cover, so do not invent snapshot fields.'],
                'showCover' => ['type' => 'boolean', 'description' => 'Only article: whether to include its existing cover if available. Defaults to true; set false for introduction and article link only. Omission preserves it on update.'],
                'articleTitle' => ['type' => 'string', 'description' => 'Read-only existing snapshot.'],
                'articleUrl' => ['type' => 'string', 'description' => 'Read-only existing snapshot.'],
                'coverImage' => ['type' => ['string', 'null'], 'description' => 'Read-only existing snapshot.'],
                'coverAlt' => ['type' => ['string', 'null'], 'description' => 'Read-only existing snapshot.'],
            ],
            'required' => ['id', 'kind'], 'additionalProperties' => false,
        ]];
    }

    /** @return array<string, mixed> */
    private function mailingContentSchema(): array
    {
        $sections = [];
        foreach (['editorial', 'monthly_idea', 'jardin_sonore', 'proposal', 'approach', 'recommendations'] as $key) {
            $sections[$key] = ['type' => 'object', 'properties' => ['enabled' => ['type' => 'boolean'], 'blocks' => 'recommendations' === $key ? ['type' => 'array', 'maxItems' => 0] : $this->mailingBlocksSchema()], 'required' => ['enabled', 'blocks'], 'additionalProperties' => false];
        }

        return ['type' => 'object', 'description' => 'Version 1 structured mailing content. For newsletter use editorial, monthly_idea, jardin_sonore, recommendations; for outreach use proposal, approach, recommendations. Every supplied section requires enabled and blocks. enabled=false hides the section without removing its content. Omitted sections remain unchanged on update. recommendations.blocks must be empty: attach catalog recommendations with the dedicated tool.', 'properties' => ['version' => ['const' => 1], 'sections' => ['type' => 'object', 'properties' => $sections, 'additionalProperties' => false]], 'required' => ['version', 'sections'], 'additionalProperties' => false];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function callMailingDraft(string $name, array $arguments): array
    {
        if (!$this->mailingWriteEnabled || null === $this->mailingDraftManager) {
            return $this->error('Mailing draft writes are disabled.');
        }
        try {
            $allowed = 'create_mailing_draft' === $name
                ? ['outreachExclusionWeeks', 'campaignType', 'structuredContent', 'requestId', 'internalTitle', 'emailSubject', 'publicTitle', 'mainText', 'introBlocks', 'preheader', 'subtitle', 'callToActionLabel', 'callToActionUrl', 'audienceMaskUuid', 'recommendations']
                : ['outreachExclusionWeeks', 'campaignType', 'structuredContent', 'campaignUuid', 'revision', 'internalTitle', 'emailSubject', 'publicTitle', 'mainText', 'introBlocks', 'preheader', 'subtitle', 'callToActionLabel', 'callToActionUrl', 'audienceMaskUuid', 'recommendations'];
            if ([] !== array_diff(array_keys($arguments), $allowed)) {
                throw new InvalidToolArguments('Unexpected argument.');
            }
            $result = 'create_mailing_draft' === $name
                ? $this->mailingDraftManager->create($arguments)
                : $this->mailingDraftManager->update($this->text($arguments, 'campaignUuid', 36), $this->withoutKey($arguments, 'campaignUuid'));
            $json = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return ['content' => [['type' => 'text', 'text' => $json]], 'isError' => false];
        } catch (InvalidToolArguments $exception) {
            return $this->error($exception->getMessage());
        } catch (JsonException) {
            return $this->error('The mailing draft result was invalid.');
        } catch (Throwable $exception) {
            return $this->error($exception instanceof InvalidArgumentException ? $exception->getMessage() : 'Mailing draft operation failed.');
        }
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function withoutKey(array $arguments, string $key): array
    {
        unset($arguments[$key]);

        return $arguments;
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function callDraft(array $arguments): array
    {
        if (!$this->draftWriteEnabled || null === $this->mailDraftWriter) {
            return $this->error('Draft writes are disabled.');
        }
        try {
            if ([] !== array_diff(array_keys($arguments), ['mailReference', 'body', 'htmlBody', 'replyAll', 'attachments'])) {
                throw new InvalidToolArguments('Unexpected argument.');
            }
            $reference = $this->text($arguments, 'mailReference', 1024);
            $body = $this->text($arguments, 'body', 10_000);
            $htmlBody = array_key_exists('htmlBody', $arguments) ? $this->draftBody($arguments, 'htmlBody', 20_000) : null;
            $replyAll = $arguments['replyAll'] ?? false;
            if (!is_bool($replyAll) || (array_key_exists('replyAll', $arguments) && null === $arguments['replyAll'])) {
                throw new InvalidToolArguments('replyAll must be a boolean.');
            }
            $attachments = $this->attachmentList($arguments);
            $result = $this->mailDraftWriter->save($reference, $body, $htmlBody, $replyAll, $attachments);
            $json = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return ['content' => [['type' => 'text', 'text' => $json]], 'isError' => in_array($result['status'], ['uncertain', 'missing'], true)];
        } catch (InvalidToolArguments $exception) {
            return $this->error($exception->getMessage());
        } catch (MailReadException $exception) {
            return $this->error('Cannot reply to a message sent by this mailbox.' === $exception->getMessage()
                ? 'A reply draft can only be created for a message from another sender.'
                : 'The source message could not be used to create a reply draft.');
        } catch (Throwable) {
            return $this->error('Draft save failed.');
        }
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function callDraftUpdate(array $arguments): array
    {
        if (!$this->draftEditEnabled || null === $this->mailDraftEditor) {
            return $this->error('Draft editing is disabled.');
        }
        try {
            if ([] !== array_diff(array_keys($arguments), ['mailReference', 'draftMessageId', 'revision', 'body', 'htmlBody', 'attachments', 'removeAttachmentIds'])) {
                throw new InvalidToolArguments('Unexpected argument.');
            }
            $reference = $this->text($arguments, 'mailReference', 1024);
            $draftMessageId = $this->text($arguments, 'draftMessageId', 255);
            $revision = $this->text($arguments, 'revision', 64);
            $body = $this->draftBody($arguments, 'body', 10_000);
            $htmlBody = array_key_exists('htmlBody', $arguments) ? $this->draftBody($arguments, 'htmlBody', 20_000) : null;
            $attachments = $this->attachmentList($arguments);
            $removeAttachmentIds = array_key_exists('removeAttachmentIds', $arguments) ? $arguments['removeAttachmentIds'] : [];
            if (!is_array($removeAttachmentIds) || !array_is_list($removeAttachmentIds) || MailDraftAttachment::MAX_COUNT < count($removeAttachmentIds)) {
                throw new InvalidToolArguments('Invalid attachment removal list.');
            }
            foreach ($removeAttachmentIds as $id) {
                if (!is_string($id) || 1 !== preg_match('/^[a-f0-9]{64}$/D', $id)) {
                    throw new InvalidToolArguments('Invalid attachment identifier.');
                }
            }
            $result = $this->mailDraftEditor->update($reference, $draftMessageId, $revision, $body, $htmlBody, $attachments, $removeAttachmentIds);
            $json = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return ['content' => [['type' => 'text', 'text' => $json]], 'isError' => !in_array($result['status'] ?? null, ['saved'], true)];
        } catch (InvalidToolArguments $exception) {
            return $this->error($exception->getMessage());
        } catch (JsonException) {
            return $this->error('The draft update returned invalid data.');
        } catch (Throwable) {
            return $this->error('Draft update failed.');
        }
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function callStandaloneDraft(array $arguments): array
    {
        if (!$this->draftComposeEnabled || null === $this->standaloneMailDraftWriter) {
            return $this->error('Standalone draft creation is disabled.');
        }
        try {
            if ([] !== array_diff(array_keys($arguments), ['recipient', 'subject', 'body', 'htmlBody', 'attachments'])) {
                throw new InvalidToolArguments('Unexpected argument.');
            }
            $recipient = $this->text($arguments, 'recipient', 254);
            if (false === filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidToolArguments('Invalid draft recipient.');
            }
            $subject = $this->text($arguments, 'subject', 255);
            $body = $this->draftBody($arguments, 'body', 10_000);
            $htmlBody = array_key_exists('htmlBody', $arguments) ? $this->draftBody($arguments, 'htmlBody', 20_000) : null;
            if (array_key_exists('attachments', $arguments)) {
                if (!is_array($arguments['attachments']) || !array_is_list($arguments['attachments'])) {
                    throw new InvalidToolArguments('Invalid attachments.');
                }
                $result = $this->standaloneMailDraftWriter->create($recipient, $subject, $body, $htmlBody, $arguments['attachments']);
            } else {
                $result = $this->standaloneMailDraftWriter->create($recipient, $subject, $body, $htmlBody);
            }
            $json = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return ['content' => [['type' => 'text', 'text' => $json]], 'isError' => !in_array($result['status'], ['saved', 'already_exists'], true)];
        } catch (InvalidToolArguments $exception) {
            return $this->error($exception->getMessage());
        } catch (JsonException) {
            return $this->error('The standalone draft result was invalid.');
        } catch (Throwable) {
            return $this->error('Standalone draft creation failed.');
        }
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function callStandaloneDraftUpdate(array $arguments): array
    {
        if (!$this->draftComposeEnabled || !$this->draftEditEnabled || null === $this->standaloneMailDraftEditor) {
            return $this->error('Standalone draft editing is disabled.');
        }
        try {
            if ([] !== array_diff(array_keys($arguments), ['draftMessageId', 'revision', 'body', 'htmlBody', 'subject', 'recipient', 'recipients', 'cc', 'bcc', 'attachments', 'removeAttachmentIds'])) {
                throw new InvalidToolArguments('Unexpected argument.');
            }
            $draftMessageId = $this->text($arguments, 'draftMessageId', 255);
            $revision = $this->text($arguments, 'revision', 64);
            if (null !== $this->generalMailDraftEditor) {
                $changes = $arguments;
                unset($changes['draftMessageId'], $changes['revision']);
                $result = $this->generalMailDraftEditor->update($draftMessageId, $revision, $changes);
                $json = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                return ['content' => [['type' => 'text', 'text' => $json]], 'isError' => 'saved' !== ($result['status'] ?? null)];
            }
            $body = $this->draftBody($arguments, 'body', 10_000);
            $htmlBody = array_key_exists('htmlBody', $arguments) ? $this->draftBody($arguments, 'htmlBody', 20_000) : null;
            $result = $this->standaloneMailDraftEditor->update($draftMessageId, $revision, $body, $htmlBody);
            $json = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return ['content' => [['type' => 'text', 'text' => $json]], 'isError' => 'saved' !== ($result['status'] ?? null)];
        } catch (InvalidToolArguments $exception) {
            return $this->error($exception->getMessage());
        } catch (Throwable) {
            return $this->error('Standalone draft update failed.');
        }
    }

    /** @param array<string, mixed> $arguments */
    private function text(array $arguments, string $name, int $maxLength): string
    {
        $value = $arguments[$name] ?? null;
        if (!is_string($value) || '' === trim($value) || mb_strlen($value) > $maxLength || 1 === preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
            throw new InvalidToolArguments("Invalid {$name}.");
        }

        return trim($value);
    }

    /** @param array<string, mixed> $arguments */
    private function draftBody(array $arguments, string $name, int $maxLength): string
    {
        $value = $arguments[$name] ?? null;
        if (!is_string($value) || '' === trim($value) || mb_strlen($value) > $maxLength || 1 === preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
            throw new InvalidToolArguments("Invalid {$name}.");
        }

        return $value;
    }

    /** @param array<string, mixed> $arguments */
    private function date(array $arguments): DateTimeImmutable
    {
        $value = $arguments['dueOn'] ?? null;
        if (!is_string($value) || 1 !== preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
            throw new InvalidToolArguments('Invalid due date.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (false === $date || $date->format('Y-m-d') !== $value) {
            throw new InvalidToolArguments('Invalid due date.');
        }

        return $date;
    }

    /** @param array<string, mixed> $arguments */
    private function optionalDueTime(array $arguments): ?string
    {
        $value = $arguments['dueTime'] ?? null;
        if (null === $value) {
            return null;
        }
        if (!is_string($value) || 1 !== preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $value)) {
            throw new InvalidToolArguments('Invalid indicative time.');
        }

        return $value;
    }

    /** @return array<string, mixed> */
    private function error(string $message): array
    {
        return ['content' => [['type' => 'text', 'text' => $message]], 'isError' => true];
    }
}
