<?php

/**
 * Pipelinq Question Answered Listener
 *
 * Hears OpenRegister's update of a ticket and, when the save answered a
 * resident's portal question, has QuestionAnsweredNotice tell them. It runs
 * inside somebody else's save, so it never lets an exception out: a missed
 * notice is a nuisance, a failed save is a lost answer.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dossier-questions/spec.md#requirement-the-answer-notice-says-the-question-was-answered
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Pipelinq\Kernel\Contracts\QuestionAnsweredNoticeInterface;
use OCA\Pipelinq\Kernel\Contracts\SchemaMapServiceInterface;
use OCA\Pipelinq\Listener\Support\QuietWrite;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Tells a resident their portal question was answered.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/dossier-questions/spec.md#requirement-the-answer-notice-says-the-question-was-answered
 */
class QuestionAnsweredListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * The notice (with OpenRegister's object service behind it) is resolved
	 * from the container only for a ticket update: this listener runs on every
	 * object update of every app.
	 *
	 * @param SchemaMapServiceInterface $schemaMap Tells a ticket from any other object.
	 * @param ContainerInterface        $container Resolves the notice that writes the resident's message.
	 * @param LoggerInterface           $logger    Records a notice that failed.
	 */
	public function __construct(
		private readonly SchemaMapServiceInterface $schemaMap,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle an update: tell the resident when it answered their question.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dossier-questions/spec.md#requirement-the-answer-notice-says-the-question-was-answered
	 */
	#[Override]
	public function handle(Event $event): void {
		// A question a resync marks answered was answered elsewhere; the resident is not told again.
		if ($event instanceof ObjectUpdatedEvent === false || (new QuietWrite())->silences(event: $event) === true) {
			return;
		}

		try {
			$this->noticeIfAnswered(event: $event);
		} catch (Throwable $e) {
			$this->logger->warning('QuestionAnsweredListener: the answer notice was skipped', ['error' => $e->getMessage()]);
		}
	}//end handle()

	/**
	 * Tell the resident when a ticket update answered their question.
	 *
	 * @param ObjectUpdatedEvent $event The update.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dossier-questions/spec.md#requirement-the-answer-notice-says-the-question-was-answered
	 */
	private function noticeIfAnswered(ObjectUpdatedEvent $event): void {
		$old = $event->getOldObject();
		$new = $event->getNewObject();
		if ($old === null || $this->schemaMap->resolveEntityType(schemaId: (string)$new->getSchema()) !== 'ticket') {
			return;
		}

		$after  = $new->getObject();
		$notice = $this->container->get(QuestionAnsweredNoticeInterface::class);
		if ($notice->isAnswered(before: $old->getObject(), after: $after) === true) {
			$notice->tell(ticket: $after, ticketId: (string)$new->getUuid());
		}
	}//end noticeIfAnswered()
}//end class
