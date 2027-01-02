<?php

/**
 * Test stub for OCA\Keepiq\Event\LinkShare\LinkShareContactsRequestedEvent.
 *
 * Mirrors the real class (keepiq `lib/Event/LinkShare/LinkShareContactsRequestedEvent.php`
 * and its parent `lib/Event/Handover/ClientDirectoryRequestedEvent.php`): the same
 * constructor and the three methods LinkShareContactsListener calls,
 * `getRequestingUid()`, `getSearch()` and `answer()`.
 *
 * Declaration only. It is scanned by psalm and phpstan so the listener type-checks
 * against the real shape, and it is never autoloaded at runtime: this app's PSR-4 map
 * covers `OCA\Pipelinq\` only, and the `class_exists()` guard yields to keepiq's own
 * class the moment keepiq is installed.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Stubs\Keepiq\Event
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Keepiq\Event\LinkShare;

use OCP\EventDispatcher\Event;

/**
 * Stub for keepiq's "which contact persons match this search?" question.
 */
class LinkShareContactsRequestedEvent extends Event {

	/**
	 * The rows answered so far.
	 *
	 * @var array<int, mixed>
	 */
	private array $rows = [];

	/**
	 * Constructor.
	 *
	 * @param string $requestingUid The signed-in user who searches.
	 * @param string $search        The search text.
	 */
	public function __construct(private readonly string $requestingUid, private readonly string $search) {
		parent::__construct();
	}//end __construct()

	/**
	 * The user whose rights the answer must respect.
	 *
	 * @return string
	 */
	public function getRequestingUid(): string {
		return $this->requestingUid;
	}//end getRequestingUid()

	/**
	 * The search text.
	 *
	 * @return string
	 */
	public function getSearch(): string {
		return $this->search;
	}//end getSearch()

	/**
	 * Add answered rows.
	 *
	 * @param array<int, mixed> $rows The rows.
	 *
	 * @return void
	 */
	public function answer(array $rows): void {
		$this->rows = array_merge($this->rows, $rows);
	}//end answer()
}//end class
