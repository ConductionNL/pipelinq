<?php

/**
 * Pipelinq ComplianceTemplates.
 *
 * Campaign template validation and storage of the compliance service.
 *
 * @category Util
 * @package  OCA\Pipelinq\Service\Support
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\Marketing\MailBlockRenderer;
use OCA\Pipelinq\Util\ObjectServiceTarget;
use Throwable;

/**
 * Campaign template validation and storage of the compliance service.
 *
 * @spec exclude shared plumbing of ComplianceService, no spec surface of its own.
 */
trait ComplianceTemplates {
	/**
	 * The token every compliant email body must embed (the renderer
	 * substitutes the unsubscribe URL on send).
	 */
	private const UNSUBSCRIBE_TOKEN = '{{'.'unsubscribe_link}}';

	/**
	 * Validate a CampaignTemplate payload against the channel's rules.
	 *
	 * For email templates the body MUST embed `{{unsubscribe_link}}`
	 * (token literally present in `bodyHtml` or `bodyText`) AND the
	 * template MUST carry the sender's physical address in a non-empty
	 * `footerOverride`. That address is what PhysicalAddressRenderer puts
	 * in the mail, at an address token (see `PhysicalAddressRenderer::TOKENS`)
	 * or at the end of the body, so a token on its own is not enough: it
	 * would render empty.
	 *
	 * Returns `null` on success or a human-readable error string on
	 * failure. Callers (controller / save path) surface the error as a
	 * field-level validation error and refuse to persist.
	 *
	 * SMS templates have no footer requirement (carriers strip
	 * footers; the CAN-SPAM rule is email-specific) — this method
	 * returns null for any non-email channel.
	 *
	 * @param array<string, mixed> $templateData CampaignTemplate payload.
	 * @param string $channel "email" or "sms".
	 *
	 * @return string|null Error message or null when valid.
	 *
	 * @spec openspec/specs/marketing-compliance/spec.md#requirement-unsubscribe-footer-enforced-on-email-templates
	 */
	public function validateTemplate(array $templateData, string $channel): ?string {
		$channel = strtolower(trim($channel));
		if ($channel !== 'email') {
			return null;
		}

		$bodyHtml = (string)($templateData['bodyHtml'] ?? '');
		$bodyText = (string)($templateData['bodyText'] ?? '');
		$footerOverride = (string)($templateData['footerOverride'] ?? '');

		$haystack = $bodyHtml . "\n" . $bodyText . "\n" . $footerOverride;

		if (str_contains($haystack, self::UNSUBSCRIBE_TOKEN) === false) {
			return sprintf(
				'Email templates must embed the %s token (GDPR Art. 7(3) withdrawal).',
				self::UNSUBSCRIBE_TOKEN
			);
		}

		if (trim($footerOverride) === '') {
			return 'Email templates must include the sender\'s physical address in the footer '
				. '(footerOverride) per CAN-SPAM § 7704(a)(5). It is placed at '
				. '{{physical_address}} / {{sender_address}} / {{company_address}} / '
				. '{{address_block}} when the body has one, and at the end otherwise.';
		}

		return null;
	}//end validateTemplate()

	/**
	 * List CampaignTemplates with pagination envelope.
	 *
	 * @param int $page 1-based page number (clamped to >= 1).
	 * @param int $limit Page size (clamped 1..100).
	 *
	 * @return array{data: array<int, array<string, mixed>>, pagination: array{page: int, limit: int, total: int, pages: int}}
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-06-rest-controllers/tasks.md#templatecontroller-task-2.8-of-giant
	 */
	public function listTemplates(int $page, int $limit): array {
		$page = max(1, $page);
		$limit = min(100, max(1, $limit));
		$all = $this->loadTemplatesRaw();
		$total = count($all);
		$slice = array_slice($all, (($page - 1) * $limit), $limit);
		return [
			'data' => $slice,
			'pagination' => [
				'page' => $page,
				'limit' => $limit,
				'total' => $total,
				'pages' => $this->computePages(total: $total, limit: $limit),
			],
		];
	}//end listTemplates()

	/**
	 * Fetch one CampaignTemplate by id.
	 *
	 * @param string $templateId Template UUID or slug.
	 *
	 * @return array<string, mixed>|null Template payload or null.
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-06-rest-controllers/tasks.md#templatecontroller-task-2.8-of-giant
	 */
	public function getTemplateById(string $templateId): ?array {
		if ($templateId === '') {
			return null;
		}

		$store = $this->templateStore();
		if ($store === null) {
			return null;
		}

		return $this->findTemplate(templateId: $templateId, store: $store);
	}//end getTemplateById()

	/**
	 * The ObjectService, register slug and campaign template schema slug, or null when any is missing.
	 *
	 * @return array{0: object, 1: string, 2: string}|null The template store.
	 */
	private function templateStore(): array|null {
		$register = $this->getRegisterSlug();
		$schema = $this->getCampaignTemplateSchemaSlug();
		$objectService = $this->getObjectService();
		if ($register === '' || $schema === '' || $objectService === null) {
			return null;
		}

		return [$objectService, $register, $schema];
	}//end templateStore()

	/**
	 * Find one campaign template as an array; null (logged) when it is not found.
	 *
	 * @param string $templateId The template id.
	 * @param array{0: object, 1: string, 2: string} $store The ObjectService, register and schema.
	 *
	 * @return array<string, mixed>|null The template.
	 */
	private function findTemplate(string $templateId, array $store): array|null {
		[$objectService, $register, $schema] = $store;
		try {
			$entity = $objectService->find(id: $templateId, options: new ObjectFindOptions(register: $register, schema: $schema));
		} catch (Throwable $e) {
			$this->logger->info(
				'ComplianceService.getTemplateById: not found',
				['templateId' => $templateId, 'exception' => $e->getMessage()]
			);
			return null;
		}

		if ($entity === null) {
			return null;
		}

		return $this->toArray(value: $entity);
	}//end findTemplate()

	/**
	 * Create a CampaignTemplate after compliance validation.
	 *
	 * Calls `validateTemplate()` for the requested channel before
	 * persisting. An invalid template is rejected with a human-readable
	 * error string; the row is never written. `createdBy` is stamped
	 * from the authenticated user id (ADR-005).
	 *
	 * @param array<string, mixed> $payload Inbound template payload.
	 * @param string $createdByUid Authenticated user id.
	 *
	 * @return array{template?: array<string, mixed>, error?: string}
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-06-rest-controllers/tasks.md#templatecontroller-task-2.8-of-giant
	 * @spec openspec/changes/marketing-block-editor/specs/mail-block-editor/spec.md#requirement-html-templates-keep-working-req-mbe-004
	 */
	public function createTemplate(array $payload, string $createdByUid): array {
		$name    = (string)($payload['name'] ?? '');
		$channel = strtolower((string)($payload['channel'] ?? ''));
		$error   = $this->createRefusal(payload: $payload, channel: $channel);
		if ($error !== null) {
			return ['error' => $error];
		}

		$owner = ['name' => $name, 'channel' => $channel, 'createdBy' => $createdByUid];
		$saved = $this->saveTemplateObject(payload: $this->newTemplateObject(payload: $payload, owner: $owner));
		if ($saved === null) {
			return ['error' => 'Could not create template'];
		}

		return ['template' => $saved];
	}//end createTemplate()

	/**
	 * Why a new template is refused: no name, no known channel, or not compliant. Null when it can be made.
	 *
	 * @param array<string, mixed> $payload Inbound template payload.
	 * @param string               $channel The channel, lower-cased.
	 *
	 * @return string|null The refusal.
	 */
	private function createRefusal(array $payload, string $channel): ?string {
		if (trim((string)($payload['name'] ?? '')) === '') {
			return 'Invalid name';
		}

		if (in_array($channel, ['email', 'sms'], true) === false) {
			return 'Invalid channel';
		}

		return $this->validateTemplate(templateData: $payload, channel: $channel);
	}//end createRefusal()

	/**
	 * The stored row of a new template: the payload's fields, who made it and when.
	 *
	 * @param array<string, mixed>  $payload Inbound template payload.
	 * @param array<string, string> $owner   The name, channel and creator.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function newTemplateObject(array $payload, array $owner): array {
		$now    = gmdate('Y-m-d\TH:i:s\Z');
		$object = $owner + $this->templateFields(payload: $payload) + [
			'editorMode' => 'html',
			'blocks' => [],
			'createdAt' => $now,
			'updatedAt' => $now,
		];

		return array_merge($object, (new MailBlockRenderer())->storedFields(input: $payload));
	}//end newTemplateObject()

	/**
	 * The text fields of a template, each empty when missing, and its article ids.
	 *
	 * @param array<string, mixed> $payload Inbound template payload.
	 *
	 * @return array<string, mixed> The fields.
	 */
	private function templateFields(array $payload): array {
		$fields = ['subject', 'bodyHtml', 'bodyText', 'senderName', 'senderEmail', 'replyTo', 'footerOverride'];
		$out    = [];
		foreach ($fields as $field) {
			$out[$field] = (string)($payload[$field] ?? '');
		}

		$out['articleIds'] = $this->normaliseArticleIds(value: ($payload['articleIds'] ?? []));
		return $out;
	}//end templateFields()

	/**
	 * Patch an existing CampaignTemplate with compliance re-validation.
	 *
	 * Any change to body / channel / footer triggers a fresh
	 * `validateTemplate()` call so an operator cannot edit a template
	 * into a non-compliant state. `createdBy` / `createdAt` are
	 * preserved from the existing row; `updatedAt` is bumped.
	 *
	 * @param string $templateId Template UUID or slug.
	 * @param array<string, mixed> $patch Patch payload.
	 *
	 * @return array{template?: array<string, mixed>, error?: string}
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-06-rest-controllers/tasks.md#templatecontroller-task-2.8-of-giant
	 * @spec openspec/changes/marketing-block-editor/specs/mail-block-editor/spec.md#requirement-html-templates-keep-working-req-mbe-004
	 */
	public function patchTemplate(string $templateId, array $patch): array {
		$existing = $this->getTemplateById(templateId: $templateId);
		if ($existing === null) {
			return ['error' => 'Template not found'];
		}

		$payload = $this->applyTemplatePatch(payload: $existing, patch: $patch);

		$channel = strtolower((string)($existing['channel'] ?? 'email'));
		$error = $this->validateTemplate(templateData: $payload, channel: $channel);
		if ($error !== null) {
			return ['error' => $error];
		}

		$payload['updatedAt'] = gmdate('Y-m-d\TH:i:s\Z');
		$saved = $this->saveTemplateObject(payload: $payload, id: $this->extractId(payload: $existing));
		if ($saved === null) {
			return ['error' => 'Could not update template'];
		}

		return ['template' => $saved];
	}//end patchTemplate()

	/**
	 * Overlay the editable string fields, article ids and stored block fields of a patch.
	 *
	 * @param array<string, mixed> $payload The existing template.
	 * @param array<string, mixed> $patch The patch.
	 *
	 * @return array<string, mixed> The patched template.
	 */
	private function applyTemplatePatch(array $payload, array $patch): array {
		$editable = ['name', 'subject', 'bodyHtml', 'bodyText', 'senderName', 'senderEmail', 'replyTo', 'footerOverride'];
		foreach ($editable as $field) {
			if (array_key_exists($field, $patch) === true && is_string($patch[$field]) === true) {
				$payload[$field] = $patch[$field];
			}
		}

		if (array_key_exists('articleIds', $patch) === true) {
			$payload['articleIds'] = $this->normaliseArticleIds(value: $patch['articleIds']);
		}

		return array_merge($payload, (new MailBlockRenderer())->storedFields(input: $patch));
	}//end applyTemplatePatch()

	/**
	 * Normalise the embedded-article list to plain, non-empty strings.
	 *
	 * The order is the marketer's and is kept: it is the order the
	 * `{{articles}}` block renders in. Duplicates are dropped, because the
	 * same article twice in one newsletter is a mistake nobody meant.
	 *
	 * @param mixed $value Whatever arrived in the request body.
	 *
	 * @return array<int, string> Article ids in the order they were given.
	 *
	 * @spec openspec/specs/marketing-blast/spec.md#requirement-a-campaign-template-may-embed-articles
	 */
	private function normaliseArticleIds(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		$out = [];
		foreach ($value as $id) {
			if (is_scalar($id) === false) {
				continue;
			}

			$id = trim((string)$id);
			if ($id !== '' && in_array($id, $out, true) === false) {
				$out[] = $id;
			}
		}

		return $out;
	}//end normaliseArticleIds()

	/**
	 * Load every CampaignTemplate via ObjectService.
	 *
	 * @return array<int, array<string, mixed>> Plain payloads.
	 */
	private function loadTemplatesRaw(): array {
		$store = $this->templateStore();
		if ($store === null) {
			return [];
		}

		$rows = $this->findTemplateRows(objectService: $store[0], register: $store[1], schema: $store[2]);

		$out = [];
		foreach ($rows as $row) {
			$out[] = $this->toArray(value: $row);
		}

		return $out;
	}//end loadTemplatesRaw()

	/**
	 * Read the campaign template rows; none (logged) when the read fails.
	 *
	 * @param object $objectService The OpenRegister ObjectService.
	 * @param string $register The register slug.
	 * @param string $schema The campaign template schema slug.
	 *
	 * @return iterable<mixed> The rows.
	 */
	private function findTemplateRows(object $objectService, string $register, string $schema): iterable {
		try {
			// OpenRegister's ObjectService::findAll() takes a single $config array;
			// register/schema travel INSIDE $config['filters'] (see prepareFindAllConfig()).
			// The old findAll(register:, schema:, filters:) named-argument form no longer
			// exists and threw "Unknown named parameter $register" at runtime.
			$rows = $objectService->findAll(config: ['filters' => ['register' => $register, 'schema' => $schema]]);
		} catch (Throwable $e) {
			$this->logger->warning(
				'ComplianceService.loadTemplatesRaw: findAll failed',
				['exception' => $e->getMessage()]
			);
			return [];
		}

		return ($rows ?? []);
	}//end findTemplateRows()

	/**
	 * Persist a CampaignTemplate via ObjectService.
	 *
	 * @param array<string, mixed> $payload Template payload.
	 * @param string|null $id Existing id when patching.
	 *
	 * @return array<string, mixed>|null Saved row or null on failure.
	 */
	private function saveTemplateObject(array $payload, ?string $id = null): ?array {
		$register = $this->getRegisterSlug();
		$schema = $this->getCampaignTemplateSchemaSlug();
		$objectService = $this->getObjectService();
		if ($register === '' || $schema === '' || $objectService === null) {
			return null;
		}

		try {
			$saved = $objectService->saveObject(
				object: $payload,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $register, schema: $schema),
					uuid: $id
				)
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'ComplianceService.saveTemplateObject: save failed',
				['exception' => $e->getMessage()]
			);
			return null;
		}

		return $this->toArray(value: $saved);
	}//end saveTemplateObject()

	/**
	 * Resolve the CampaignTemplate schema slug from app config.
	 *
	 * @return string Schema slug.
	 */
	private function getCampaignTemplateSchemaSlug(): string {
		$slug = $this->appConfig->getValueString(AppIdentity::APP_ID, 'campaignTemplate_schema', '');
		if ($slug !== '') {
			return $slug;
		}

		return 'campaignTemplate';
	}//end getCampaignTemplateSchemaSlug()
}//end trait
