<?php

/**
 * Test stub for OCA\Integriq\Event\CustomerContactsQueryEvent.
 *
 * Mirrors the real class (integriq `lib/Event/CustomerContactsQueryEvent.php`,
 * integriq change klantcontacten-served, integriq#4087) verbatim: parameter
 * names, order and defaults. A stub that differs from the contract would
 * encode the caller's bug as correct.
 *
 * Declaration only. It is scanned by psalm and phpstan (both read
 * tests/Stubs) and loaded by tests/bootstrap.php only when the real class is
 * absent. This app's PSR-4 map covers `OCA\Pipelinq\` only, so production
 * never loads it.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Stubs\Integriq\Event
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Integriq\Event;

use OCP\EventDispatcher\Event;

if (class_exists(CustomerContactsQueryEvent::class, false) === false) {
	/**
	 * Asks every app that holds contact moments for one page of klantcontacten.
	 */
	class CustomerContactsQueryEvent extends Event {

		/**
		 * The answers, keyed by app id.
		 *
		 * @var array<string, array{results: array<int, array<string, mixed>>, count: int}>
		 */
		private array $answers = [];

		/**
		 * Constructor.
		 *
		 * @param string      $userId   The signed-in account the answer is for.
		 * @param int         $page     The 1-based page asked for.
		 * @param int         $pageSize The page size.
		 * @param string|null $uuid     One klantcontact asked for by uuid, or null for a list.
		 */
		public function __construct(
			public readonly string $userId,
			public readonly int $page,
			public readonly int $pageSize,
			public readonly ?string $uuid = null,
		) {
		}//end __construct()

		/**
		 * Answer for one app.
		 *
		 * @param string                           $appId   The app id answering.
		 * @param array<int, array<string, mixed>> $results The klantcontacten on the asked page.
		 * @param int                              $count   How many klantcontacten the app holds in total.
		 *
		 * @return void
		 */
		public function answer(string $appId, array $results, int $count): void {
			$this->answers[$appId] = ['results' => array_values($results), 'count' => max(0, $count)];
		}//end answer()

		/**
		 * Every answer given, keyed by app id.
		 *
		 * @return array<string, array{results: array<int, array<string, mixed>>, count: int}>
		 */
		public function getAnswers(): array {
			return $this->answers;
		}//end getAnswers()
	}//end class
}//end if
