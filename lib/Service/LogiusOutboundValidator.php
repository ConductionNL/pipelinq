<?php

/**
 * LogiusOutboundValidator
 *
 * Checks a Berichtenbox message against the BBK 1.7 outbound rules.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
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
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/berichtenbox/spec.md#REQ-BBK-010
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DOMDocument;
use RuntimeException;

/**
 * Validates an outbound Berichtenbox message: subject, XHTML body and attachments.
 *
 * @spec openspec/specs/berichtenbox/spec.md#REQ-BBK-010
 */
final class LogiusOutboundValidator {

	/**
	 * Validate that a message conforms to BBK 1.7 outbound rules.
	 *
	 * @param array $message The candidate message.
	 *
	 * @return void
	 *
	 * @throws RuntimeException On any validation failure (with reason).
	 * @spec openspec/specs/berichtenbox/spec.md#REQ-BBK-010
	 */
	public function validate(array $message): void {
		$subject = (string)($message['subject'] ?? '');
		if ($subject === '' || mb_strlen($subject) > LogiusConnector::MAX_SUBJECT_CHARS) {
			throw new RuntimeException('subject must be 1.. ' . LogiusConnector::MAX_SUBJECT_CHARS . ' chars.');
		}

		$body = (string)($message['body'] ?? '');
		if ($body === '') {
			throw new RuntimeException('body must be non-empty XHTML strict.');
		}

		$this->assertWellFormedXhtml(body: $body);
		$this->validateAttachments(attachments: ($message['attachments'] ?? []));
	}//end validate()

	/**
	 * Assert a message body is well-formed XHTML strict.
	 *
	 * @param string $body The message body.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the body does not parse as well-formed XML.
	 */
	private function assertWellFormedXhtml(string $body): void {
		// XHTML strict validation: must parse as well-formed XML.
		$previous = libxml_use_internal_errors(true);
		try {
			$doc = new DOMDocument();
			$wrapped = '<?xml version="1.0" encoding="UTF-8"?><root>' . $body . '</root>';
			if ($doc->loadXML($wrapped) === false) {
				throw new RuntimeException('body is not valid XHTML strict.');
			}
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors($previous);
		}
	}//end assertWellFormedXhtml()

	/**
	 * Validate the outbound attachments list (shape, mime allow-list, total size).
	 *
	 * @param mixed $attachments The candidate attachments value.
	 *
	 * @return void
	 *
	 * @throws RuntimeException On any validation failure (with reason).
	 */
	private function validateAttachments(mixed $attachments): void {
		if (is_array($attachments) === false) {
			throw new RuntimeException('attachments must be an array.');
		}

		$totalSize = 0;
		foreach ($attachments as $att) {
			if (is_array($att) === false) {
				throw new RuntimeException('attachment entries must be arrays.');
			}

			$mime = (string)($att['mime'] ?? '');
			if (in_array($mime, LogiusConnector::ALLOWED_MIME, true) === false) {
				throw new RuntimeException('attachment mime must be PDF/PNG/JPG.');
			}

			$totalSize += (int)($att['sizeBytes'] ?? 0);
		}

		if ($totalSize > LogiusConnector::MAX_ATTACHMENT_BYTES) {
			throw new RuntimeException('attachments total size exceeds 25 MB.');
		}
	}//end validateAttachments()

}//end class
