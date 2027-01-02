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

use OCA\OpenRegister\Service\Gdpr\ErasureRequest;

/**
 * Minimal DataSubjectErasedEvent stub, with the constructor of the real event.
 */
class DataSubjectErasedEvent extends Event {
	/**
	 * Constructor.
	 *
	 * @param ErasureRequest       $request The erasure as requested.
	 * @param array<string, mixed> $summary The erasure summary.
	 */
	public function __construct(
		private readonly ErasureRequest $request,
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
		return $this->request->subjectId;
	}//end getSubjectId()

	/**
	 * The type filter of the request.
	 *
	 * @return string|null The type.
	 */
	public function getType(): ?string {
		return $this->request->type;
	}//end getType()

	/**
	 * The erase mode.
	 *
	 * @return string The mode.
	 */
	public function getEraseMode(): string {
		return (string)($this->summary['eraseMode'] ?? $this->request->eraseMode);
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
