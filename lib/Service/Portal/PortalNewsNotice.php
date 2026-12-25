<?php

/**
 * Pipelinq PortalNewsNotice.
 *
 * News from the organisation in the client's portal inbox, under the rule
 * key `pipelinq.news`: portaliq lists it in the inbox and e-mails it only to
 * a resident who switched news on (portaliq a-resident-opts-in-to-news).
 *
 * @category  Service
 * @package   OCA\Pipelinq\Service\Portal
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-client-opts-in-to-news-in-the-portal-req-cmp-005
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Portal;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\Contracts\PortalContributionInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalNewsNoticeInterface;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes a news message to a resident's portal inbox.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-client-opts-in-to-news-in-the-portal-req-cmp-005
 */
class PortalNewsNotice implements PortalNewsNoticeInterface {

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService Writes the message as the system.
	 * @param LoggerInterface        $logger        Records a message that could not be written.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Write one news message. Never throws.
	 *
	 * @param string $subjectRef   The resident's portal subject reference.
	 * @param string $title        The news title.
	 * @param string $text         The news text.
	 * @param string $organisation The portal organisation that sends it.
	 *
	 * @return bool Whether the message was written.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-client-opts-in-to-news-in-the-portal-req-cmp-005
	 */
	#[Override]
	public function tell(string $subjectRef, string $title, string $text, string $organisation): bool {
		$subjectRef   = trim($subjectRef);
		$title        = trim($title);
		$organisation = trim($organisation);
		if ($subjectRef === '' || $title === '' || $organisation === '') {
			return false;
		}

		return $this->write(
			message: self::message(
				parts: ['subjectRef' => $subjectRef, 'title' => $title, 'text' => $text, 'organisation' => $organisation]
			)
		);
	}//end tell()

	/**
	 * The inbox message of one news item.
	 *
	 * @param array<string, string> $parts The trimmed subjectRef, title, organisation and the text.
	 *
	 * @return array<string, mixed> The message object.
	 */
	private static function message(array $parts): array {
		return [
			'subjectRef' => $parts['subjectRef'],
			'subject' => $parts['title'],
			'body' => trim($parts['text']),
			'read' => false,
			'receivedAt' => gmdate('c'),
			'ruleKey' => PortalContributionInterface::RULE_NEWS,
			// Portaliq's inbox shows a row only to the session of the same organisation.
			'organisation' => $parts['organisation'],
		];
	}//end message()

	/**
	 * Save the message, and say whether it was written.
	 *
	 * @param array<string, mixed> $message The message object.
	 *
	 * @return bool True when written.
	 */
	private function write(array $message): bool {
		try {
			// Not under runAsSystem: a system operation withholds OpenRegister's
			// creation event, and portaliq mails the message from that event.
			$this->objectService->saveObject(
				object: $message,
				options: self::messageOptions(),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->logger->warning('PortalNewsNotice: the news message could not be written', ['error' => $e->getMessage()]);
			return false;
		}

		return true;
	}//end write()

	/**
	 * Save options aimed at the portal message schema.
	 *
	 * @return ObjectSaveOptions The options.
	 */
	private static function messageOptions(): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(
				register: QuestionAnsweredNotice::PORTAL_MESSAGE_REGISTER,
				schema: QuestionAnsweredNotice::PORTAL_MESSAGE_SCHEMA
			)
		);
	}//end messageOptions()
}//end class
