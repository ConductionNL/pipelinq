<?php

/**
 * Test stub for OCA\Humaniq\Event\TimeEntryRequestedEvent.
 *
 * Mirrors the real class (humaniq `lib/Event/TimeEntryRequestedEvent.php` with
 * its `AnswersCommand` trait, merged into humaniq `development` on
 * 2026-11-28, humaniq#1378): the same constructor and the same answer methods.
 *
 * Declaration only. It is scanned by psalm and phpstan so the booking request
 * type-checks against the real shape, and it is never autoloaded at runtime:
 * this app's PSR-4 map covers `OCA\Pipelinq\` only, and the `class_exists()`
 * guard yields to humaniq's own class the moment humaniq is installed.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Stubs\Humaniq\Event
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Humaniq\Event;

use OCP\EventDispatcher\Event;

if (class_exists(TimeEntryRequestedEvent::class) === false) {
	/**
	 * Stub for humaniq's "book these hours" command.
	 */
	class TimeEntryRequestedEvent extends Event {

		/**
		 * Constructor.
		 *
		 * @param string               $sourceApp The asking app's id.
		 * @param array<string, mixed> $request   The booking.
		 */
		public function __construct(private readonly string $sourceApp, private readonly array $request) {
			parent::__construct();
		}//end __construct()

		/**
		 * The asking app's id.
		 *
		 * @return string
		 */
		public function getSourceApp(): string {
			return $this->sourceApp;
		}//end getSourceApp()

		/**
		 * The request.
		 *
		 * @return array<string, mixed>
		 */
		public function getRequest(): array {
			return $this->request;
		}//end getRequest()

		/**
		 * The answer, or null.
		 *
		 * @return array<string, mixed>|null
		 */
		public function getResult(): ?array {
			return null;
		}//end getResult()

		/**
		 * The refusal, or null.
		 *
		 * @return array{code: string, reason: string}|null
		 */
		public function getRefusal(): ?array {
			return null;
		}//end getRefusal()

		/**
		 * Whether a listener answered or refused.
		 *
		 * @return bool
		 */
		public function isHandled(): bool {
			return false;
		}//end isHandled()
	}//end class
}//end if
