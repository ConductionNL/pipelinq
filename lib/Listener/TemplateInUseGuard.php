<?php

/**
 * Pipelinq TemplateInUseGuard.
 *
 * Refuses deleting a mail template that a scheduled mailing still uses, from
 * any screen, naming the mailing that uses it.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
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
 *
 * @spec openspec/specs/marketing-mail-templates/spec.md#REQ-MMT-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectDeletingEvent;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Util\ResolvesRegister;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use OCP\IL10N;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Vetoes the delete of a template a scheduled mailing references.
 *
 * Listens on OpenRegister's stoppable pre-delete event, which the soft and the
 * permanent delete both dispatch, so the rule holds for the Templates page, the
 * API and any other writer alike.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/marketing-mail-templates/spec.md#REQ-MMT-001
 */
class TemplateInUseGuard implements IEventListener {
	use ResolvesRegister;

	/**
	 * The mailing status that blocks a template delete.
	 *
	 * @var string
	 */
	public const BLOCKING_STATUS = 'scheduled';

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister object service.
	 * @param IAppConfig             $appConfig     App config (register and schema ids).
	 * @param IL10N                  $l10n          Translator for the refusal.
	 * @param LoggerInterface        $logger        Logger.
	 */
	public function __construct(
		private ObjectServiceInterface $objectService,
		private IAppConfig $appConfig,
		private IL10N $l10n,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Refuse the delete when the object is a template a scheduled mailing uses.
	 *
	 * @param Event $event The pre-delete event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/marketing-mail-templates/spec.md#REQ-MMT-001
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectDeletingEvent) === false) {
			return;
		}

		$template = $event->getObject();
		if ($this->isTemplate(object: $template) === false) {
			return;
		}

		$mailing = $this->scheduledMailingUsing(templateId: (string)$template->getUuid());
		if ($mailing === null) {
			return;
		}

		$event->setErrors(
			[
				'message' => $this->l10n->t('This template is used by the scheduled mailing %s', [$mailing]),
			]
		);
		$event->stopPropagation();
	}//end handle()

	/**
	 * Whether the object is a campaign template.
	 *
	 * @param ObjectEntity $object The object about to be deleted.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/marketing-mail-templates/spec.md#REQ-MMT-001
	 */
	private function isTemplate(ObjectEntity $object): bool {
		$schema = (string)$object->getSchema();
		$configured = $this->appConfig->getValueString(AppIdentity::APP_ID, 'campaignTemplate_schema', '');

		return $schema !== '' && $configured !== '' && $schema === $configured;
	}//end isTemplate()

	/**
	 * The name of a scheduled mailing that references the template, if any.
	 *
	 * @param string $templateId The template UUID.
	 *
	 * @return string|null The mailing's name, a placeholder when the mailings
	 *                     cannot be read, or null when none uses it.
	 *
	 * @spec openspec/specs/marketing-mail-templates/spec.md#REQ-MMT-001
	 */
	private function scheduledMailingUsing(string $templateId): ?string {
		$register = $this->resolvedRegisterId();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'blast_schema', '');
		if (in_array('', [$templateId, $register, $schema], true) === true) {
			return null;
		}

		try {
			$rows = $this->blockingRows(target: ['register' => $register, 'schema' => $schema], templateId: $templateId);
		} catch (Throwable $e) {
			// Unreadable mailings: refuse rather than risk deleting a template a
			// scheduled send still needs.
			$this->logger->warning('TemplateInUseGuard: mailings not readable', ['template' => $templateId, 'exception' => $e->getMessage()]);
			return $this->l10n->t('(the mailings could not be checked)');
		}

		return self::blockingMailingName(rows: $rows, templateId: $templateId);
	}//end scheduledMailingUsing()

	/**
	 * The scheduled mailings that use the template.
	 *
	 * @param array{register: string, schema: string} $target     The register slug and the mailing schema slug.
	 * @param string                                  $templateId The template UUID.
	 *
	 * @return mixed The mailing rows, as the object service answers.
	 */
	private function blockingRows(array $target, string $templateId): mixed {
		return $this->objectService->findAll(
			config: [
				'filters' => [
					'register' => $target['register'],
					'schema' => $target['schema'],
					'templateId' => $templateId,
					'status' => self::BLOCKING_STATUS,
				],
				'limit' => 10,
			],
			_rbac: false,
			_multitenancy: false
		);
	}//end blockingRows()

	/**
	 * The name of the first scheduled mailing among the rows that uses the template.
	 *
	 * @param iterable<mixed> $rows       The mailings read.
	 * @param string          $templateId The template UUID.
	 *
	 * @return string|null The mailing's name, or null when none uses it.
	 *
	 * @spec openspec/specs/marketing-mail-templates/spec.md#REQ-MMT-001
	 */
	private static function blockingMailingName(iterable $rows, string $templateId): ?string {
		foreach ($rows as $row) {
			$data = (self::rowData(row: $row) ?? []);
			if (self::blocks(data: $data, templateId: $templateId) === true) {
				return (string)($data['name'] ?? '');
			}
		}

		return null;
	}//end blockingMailingName()

	/**
	 * Whether a mailing's data is a scheduled send of the template.
	 *
	 * @param array<string, mixed> $data       The mailing's data.
	 * @param string               $templateId The template UUID.
	 *
	 * @return bool
	 */
	private static function blocks(array $data, string $templateId): bool {
		return (string)($data['templateId'] ?? '') === $templateId
			&& (string)($data['status'] ?? '') === self::BLOCKING_STATUS;
	}//end blocks()

	/**
	 * A mailing row's data, whether it came as an entity or an array; null otherwise.
	 *
	 * @param mixed $row One row of the read.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function rowData(mixed $row): ?array {
		if ($row instanceof ObjectEntity) {
			return (array)$row->getObject();
		}

		if (is_array($row) === true) {
			return $row;
		}

		return null;
	}//end rowData()
}//end class
