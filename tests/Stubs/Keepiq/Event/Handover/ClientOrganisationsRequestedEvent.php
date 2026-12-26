<?php

/**
 * Test stub for OCA\Keepiq\Event\Handover\ClientOrganisationsRequestedEvent.
 *
 * Mirrors the real class (keepiq `lib/Event/Handover/ClientOrganisationsRequestedEvent.php`
 * and its parent `ClientDirectoryRequestedEvent.php`): the same constructor and the two
 * methods ClientOrganisationsListener calls, `getStaffUid()` and `answer()`.
 *
 * Declaration only. It is scanned by psalm and phpstan so the listener type-checks
 * against the real shape, and it is never autoloaded at runtime: this app's PSR-4 map
 * covers `OCA\Pipelinq\` only.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Stubs\Keepiq\Event\Handover
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Keepiq\Event\Handover;

use OCP\EventDispatcher\Event;

/**
 * Stub for keepiq's "which client organisations may this staff member hand over to?" question.
 */
class ClientOrganisationsRequestedEvent extends Event {

	/**
	 * The rows answered so far.
	 *
	 * @var array<int, mixed>
	 */
	private array $rows = [];

	/**
	 * Constructor.
	 *
	 * @param string $staffUid The Nextcloud uid of the staff member.
	 */
	public function __construct(private readonly string $staffUid) {
		parent::__construct();
	}//end __construct()

	/**
	 * The staff member asked for.
	 *
	 * @return string
	 */
	public function getStaffUid(): string {
		return $this->staffUid;
	}//end getStaffUid()

	/**
	 * Answer the question with a list of `{id, name}` rows.
	 *
	 * @param array<int, mixed> $rows The rows.
	 *
	 * @return void
	 */
	public function answer(array $rows): void {
		foreach ($rows as $row) {
			$this->rows[] = $row;
		}
	}//end answer()

	/**
	 * The rows answered so far.
	 *
	 * @return array<int, mixed>
	 */
	public function getRows(): array {
		return $this->rows;
	}//end getRows()
}//end class
