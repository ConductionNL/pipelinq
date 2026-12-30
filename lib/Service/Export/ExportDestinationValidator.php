<?php

/**
 * Pipelinq ExportDestinationValidator.
 *
 * Checks an export destination before it is stored: a name, a known type, a
 * connector source and path for a file sink, and existing recipients for a
 * mailed report.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Export
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2024 Conduction B.V.
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#REQ-BIE-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Export;

use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\IGroupManager;
use OCP\IUserManager;

/**
 * Refuses an export destination that is incomplete or mails an unknown recipient.
 *
 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#REQ-BIE-001
 */
class ExportDestinationValidator {
	/**
	 * Constructor.
	 *
	 * @param IUserManager|null  $userManager  Checks that a mail recipient user exists.
	 * @param IGroupManager|null $groupManager Checks that a mail recipient group exists.
	 */
	public function __construct(
		private ?IUserManager $userManager=null,
		private ?IGroupManager $groupManager=null,
	) {
	}//end __construct()

	/**
	 * Validate destination input.
	 *
	 * @param array<string, mixed> $data The config.
	 *
	 * @return void
	 *
	 * @throws OCSBadRequestException On invalid input.
	 *
	 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#REQ-BIE-001
	 */
	public function validate(array $data): void {
		if (trim((string)($data['name'] ?? '')) === '') {
			throw new OCSBadRequestException('Destination name is required.');
		}

		$type = (string)($data['type'] ?? '');
		if (in_array($type, ExportDestinationService::TYPES, true) === false) {
			throw new OCSBadRequestException("Unsupported destination type '{$type}'.");
		}

		if ($type === ExportDestinationService::TYPE_MAIL) {
			$this->validateRecipients(recipients: $data['recipients'] ?? null);
			return;
		}

		if (trim((string)($data['connectorSourceId'] ?? '')) === '') {
			throw new OCSBadRequestException('An OpenConnector source is required for credentials.');
		}

		if (trim((string)($data['pathTemplate'] ?? '')) === '') {
			throw new OCSBadRequestException('A path template is required.');
		}
	}//end validate()

	/**
	 * Require at least one mail recipient, each a user or group that exists.
	 *
	 * @param mixed $recipients The recipients as posted.
	 *
	 * @return void
	 *
	 * @throws OCSBadRequestException When there is none, or one is malformed or unknown.
	 *
	 * @spec openspec/specs/report-periods-and-delivery/spec.md
	 */
	private function validateRecipients(mixed $recipients): void {
		if (is_array($recipients) === false || $recipients === []) {
			throw new OCSBadRequestException('A mailed report needs at least one recipient.');
		}

		$missing = $this->missingRecipient(recipients: $recipients);
		if ($missing !== null) {
			throw new OCSBadRequestException("Recipient '{$missing}' does not exist.");
		}
	}//end validateRecipients()

	/**
	 * The first recipient that is malformed or does not exist, or null when
	 * every one is a user or group that exists.
	 *
	 * @param mixed $recipients The recipients.
	 *
	 * @return string|null The recipient as `type:id`, or null.
	 *
	 * @spec openspec/specs/report-periods-and-delivery/spec.md
	 */
	public function missingRecipient(mixed $recipients): ?string {
		if (is_array($recipients) === false || $recipients === []) {
			return '';
		}

		foreach ($recipients as $recipient) {
			$type = '';
			$id = '';
			if (is_array($recipient) === true) {
				$type = (string)($recipient['type'] ?? '');
				$id = trim((string)($recipient['id'] ?? ''));
			}

			if ($this->recipientExists(type: $type, id: $id) === false) {
				return $type . ':' . $id;
			}
		}

		return null;
	}//end missingRecipient()

	/**
	 * Whether a recipient is a user or group that exists.
	 *
	 * @param string $type 'user' or 'group'.
	 * @param string $id The user or group id.
	 *
	 * @return bool
	 */
	private function recipientExists(string $type, string $id): bool {
		if ($id === '') {
			return false;
		}

		return match ($type) {
			'user' => ($this->userManager?->userExists($id) === true),
			'group' => ($this->groupManager?->groupExists($id) === true),
			default => false,
		};
	}//end recipientExists()
}//end class
