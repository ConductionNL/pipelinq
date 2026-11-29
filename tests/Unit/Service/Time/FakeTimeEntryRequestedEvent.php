<?php

/**
 * Stand-in for humaniq's TimeEntryRequestedEvent in the billing-line booking tests.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Time
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Time;

use OCP\EventDispatcher\Event;

/**
 * Stand-in for humaniq's TimeEntryRequestedEvent: the same answer methods.
 */
class FakeTimeEntryRequestedEvent extends Event {

	/**
	 * The answer.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $result = null;

	/**
	 * The refusal.
	 *
	 * @var array{code: string, reason: string}|null
	 */
	private ?array $refusal = null;

	/**
	 * Constructor.
	 *
	 * @param string               $sourceApp The asking app.
	 * @param array<string, mixed> $request   The request.
	 */
	public function __construct(public readonly string $sourceApp, public readonly array $request) {
		parent::__construct();
	}//end __construct()

	/**
	 * Answer the command.
	 *
	 * @param array<string, mixed> $result The answer.
	 *
	 * @return void
	 */
	public function setAnswer(array $result): void {
		$this->result = $result;
	}//end setAnswer()

	/**
	 * Refuse the command.
	 *
	 * @param string $code   The code.
	 * @param string $reason The reason.
	 *
	 * @return void
	 */
	public function refuse(string $code, string $reason): void {
		$this->refusal = ['code' => $code, 'reason' => $reason];
	}//end refuse()

	/**
	 * The answer.
	 *
	 * @return array<string, mixed>|null
	 */
	public function getResult(): ?array {
		return $this->result;
	}//end getResult()

	/**
	 * The refusal.
	 *
	 * @return array{code: string, reason: string}|null
	 */
	public function getRefusal(): ?array {
		return $this->refusal;
	}//end getRefusal()

	/**
	 * Whether a listener answered or refused.
	 *
	 * @return bool
	 */
	public function isHandled(): bool {
		return $this->result !== null || $this->refusal !== null;
	}//end isHandled()
}//end class
