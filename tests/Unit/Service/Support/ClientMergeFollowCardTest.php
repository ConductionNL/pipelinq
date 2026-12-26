<?php

/**
 * Unit tests for the ClientMergeFollowCard trait: the merged-away address book card follows a merge and its reversal.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Helper of the client merge listener, the merge spec carries the scenarios.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\MergedAwayCardInterface;
use OCA\Pipelinq\Listener\MergeMove;
use OCA\Pipelinq\Service\Support\ClientMergeFollowCard;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The card of a merged-away client follows the merge.
 */
class ClientMergeFollowCardTest extends TestCase {

	/**
	 * An object entity answering the given data.
	 *
	 * @param array<string, mixed> $data The object data.
	 *
	 * @return ObjectEntityInterface The entity.
	 */
	private function entity(array $data): ObjectEntityInterface {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getObject')->willReturn($data);

		return $entity;
	}

	/**
	 * A host of the trait over the given collaborators.
	 *
	 * @param MergedAwayCardInterface $card    The card.
	 * @param ObjectServiceInterface  $objects The object service.
	 * @param LoggerInterface         $logger  The logger.
	 *
	 * @return object The host with a public `follow` method.
	 */
	private function host(MergedAwayCardInterface $card, ObjectServiceInterface $objects, LoggerInterface $logger): object {
		return new class ($card, $objects, $logger) {
			use ClientMergeFollowCard;

			public function __construct(
				private MergedAwayCardInterface $card,
				private ObjectServiceInterface $objects,
				private LoggerInterface $logger,
			) {
			}

			public function follow(MergeMove $move, bool $reversal): void {
				$this->followCard($move, $reversal);
			}
		};
	}

	/**
	 * A merge marks the card with the survivor's uuid and name.
	 *
	 * @return void
	 */
	public function testMergeMarksTheCardWithTheSurvivor(): void {
		$card = $this->createMock(MergedAwayCardInterface::class);
		$card->expects($this->once())->method('mark')->with('uid-1', 'into-9', 'Acme BV');
		$card->expects($this->never())->method('unmark');
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn($this->entity(['name' => ' Acme BV ']));

		$this->host($card, $objects, $this->createMock(LoggerInterface::class))
			->follow(new MergeMove($this->entity(['contactsUid' => ' uid-1 ']), 'from-1', 'into-9'), false);
	}

	/**
	 * A survivor without a name is named by its uuid.
	 *
	 * @return void
	 */
	public function testNamelessSurvivorFallsBackToItsUuid(): void {
		$card = $this->createMock(MergedAwayCardInterface::class);
		$card->expects($this->once())->method('mark')->with('uid-1', 'into-9', 'into-9');
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn(null);

		$this->host($card, $objects, $this->createMock(LoggerInterface::class))
			->follow(new MergeMove($this->entity(['contactsUid' => 'uid-1']), 'from-1', 'into-9'), false);
	}

	/**
	 * A reversal unmarks the card and does not look the survivor up.
	 *
	 * @return void
	 */
	public function testReversalUnmarksTheCard(): void {
		$card = $this->createMock(MergedAwayCardInterface::class);
		$card->expects($this->once())->method('unmark')->with('uid-1');
		$card->expects($this->never())->method('mark');
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('find');

		$this->host($card, $objects, $this->createMock(LoggerInterface::class))
			->follow(new MergeMove($this->entity(['contactsUid' => 'uid-1']), 'from-1', 'into-9'), true);
	}

	/**
	 * A record without a card touches nothing.
	 *
	 * @return void
	 */
	public function testRecordWithoutACardIsLeftAlone(): void {
		$card = $this->createMock(MergedAwayCardInterface::class);
		$card->expects($this->never())->method('mark');
		$card->expects($this->never())->method('unmark');

		$this->host($card, $this->createMock(ObjectServiceInterface::class), $this->createMock(LoggerInterface::class))
			->follow(new MergeMove($this->entity(['contactsUid' => '  ']), 'from-1', 'into-9'), false);
	}

	/**
	 * A card that cannot be updated is logged and does not stop the merge.
	 *
	 * @return void
	 */
	public function testFailureIsLoggedNotThrown(): void {
		$card = $this->createMock(MergedAwayCardInterface::class);
		$card->method('unmark')->willThrowException(new RuntimeException('dav down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('address book card'),
			['uid' => 'uid-1', 'survivor' => 'into-9', 'reversal' => true, 'error' => 'dav down']
		);

		$this->host($card, $this->createMock(ObjectServiceInterface::class), $logger)
			->follow(new MergeMove($this->entity(['contactsUid' => 'uid-1']), 'from-1', 'into-9'), true);
	}
}//end class
