<?php

/**
 * Minimal OpenRegister DataSubjectErasedEvent stub.
 *
 * Mirrors openregister `lib/Event/DataSubjectErasedEvent.php`: the subject, type, mode and summary of a carried-out erasure.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Stubs\Event
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;

use OCP\EventDispatcher\Event;

/**
 * Minimal DataSubjectErasedEvent stub.
 */
class DataSubjectErasedEvent extends Event {
	/**
	 * Constructor.
	 *
	 * @param string               $subjectId The erased subject value.
	 * @param string|null          $type      The type filter of the request.
	 * @param string               $eraseMode The erase mode.
	 * @param array<string, mixed> $summary   The erasure summary.
	 */
	public function __construct(
		private readonly string $subjectId,
		private readonly ?string $type = null,
		private readonly string $eraseMode = 'pseudonymise',
		private readonly array $summary = [],
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * The erased subject value.
	 *
	 * @return string The subject.
	 */
	public function getSubjectId(): string {
		return $this->subjectId;
	}//end getSubjectId()

	/**
	 * The type filter of the request.
	 *
	 * @return string|null The type.
	 */
	public function getType(): ?string {
		return $this->type;
	}//end getType()

	/**
	 * The erase mode.
	 *
	 * @return string The mode.
	 */
	public function getEraseMode(): string {
		return $this->eraseMode;
	}//end getEraseMode()

	/**
	 * The erasure summary.
	 *
	 * @return array<string, mixed> The summary.
	 */
	public function getSummary(): array {
		return $this->summary;
	}//end getSummary()
}//end class
