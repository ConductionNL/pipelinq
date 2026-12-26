<?php

/**
 * Tests for TicketSatisfactionListener.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-ticket-keeps-the-customers-rating-of-it
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\Pipelinq\Listener\DeferredHandlers;
use OCA\Pipelinq\Listener\TicketSatisfactionListener;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

require_once __DIR__ . '/RecordingDeferralService.php';

/**
 * TicketSatisfactionListener queues the rated ticket and writes its rating.
 */
class TicketSatisfactionListenerTest extends TestCase {

	private const RESPONSE_SCHEMA = 'sch-response';

	private RecordingDeferralService $deferral;

	/** @var array<int, array<string, mixed>> */
	private array $saved = [];

	private ?ObjectEntity $stored = null;

	/**
	 * A listener over a recording deferral and an object service that holds one ticket.
	 *
	 * @return TicketSatisfactionListener
	 */
	private function listener(): TicketSatisfactionListener {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				'surveyResponse_schema' => self::RESPONSE_SCHEMA,
				'ticket_schema' => 'sch-ticket',
				'register' => 'reg-1',
				default => $default,
			}
		);

		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(fn () => $this->stored);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object) {
				$this->saved[] = $object;
				return new ObjectEntity();
			}
		);

		$this->deferral = new RecordingDeferralService();

		return new TicketSatisfactionListener($objects, $config, $this->deferral, $this->createMock(LoggerInterface::class), registerResolver: new RegisterResolverService(appConfig: $config));
	}//end listener()

	/**
	 * An object entity.
	 *
	 * @param array<string, mixed> $data   The object's data.
	 * @param string               $schema The schema id.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $data, string $schema = self::RESPONSE_SCHEMA): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('resp-1');
		$entity->setSchema($schema);
		$entity->setObject($data);
		return $entity;
	}//end entity()

	public function testARatedResponseQueuesItsTicketWithTheRatingOnly(): void {
		$listener = $this->listener();
		$listener->handle(new ObjectCreatedEvent($this->entity(['linkedEntityId' => 't-1', 'averageRating' => 4.8, 'npsScore' => 9, 'verbatim' => 'Top'])));

		$this->assertSame([['handler' => 'ticket-satisfaction', 'uuid' => 't-1', 'rating' => 4.8]], $this->deferral->entries);
		$this->assertSame(['ticket-satisfaction|t-1'], $this->deferral->dedupeKeys);
	}//end testARatedResponseQueuesItsTicketWithTheRatingOnly()

	public function testAResponseWithoutARatingOrRecordOrOutOfScaleIsLeftAlone(): void {
		$listener = $this->listener();
		$listener->handle(new ObjectCreatedEvent($this->entity(['linkedEntityId' => 't-1', 'verbatim' => 'Top'])));
		$listener->handle(new ObjectCreatedEvent($this->entity(['averageRating' => 4])));
		$listener->handle(new ObjectCreatedEvent($this->entity(['linkedEntityId' => 't-1', 'averageRating' => 9])));
		$listener->handle(new ObjectCreatedEvent($this->entity(['linkedEntityId' => 't-1', 'averageRating' => 4], 'sch-other')));
		$this->assertSame([], $this->deferral->entries);
	}//end testAResponseWithoutARatingOrRecordOrOutOfScaleIsLeftAlone()

	/**
	 * The scale is 1 to 5 with both ends included; below 1, above 5 or a blank record is left alone.
	 *
	 * @return void
	 */
	public function testTheRatingScaleIncludesBothEnds(): void {
		$listener = $this->listener();
		$listener->handle(new ObjectCreatedEvent($this->entity(['linkedEntityId' => 't-1', 'averageRating' => 1])));
		$listener->handle(new ObjectCreatedEvent($this->entity(['linkedEntityId' => 't-2', 'averageRating' => 5])));
		$listener->handle(new ObjectCreatedEvent($this->entity(['linkedEntityId' => 't-3', 'averageRating' => 0.9])));
		$listener->handle(new ObjectCreatedEvent($this->entity(['linkedEntityId' => 't-4', 'averageRating' => 5.1])));
		$listener->handle(new ObjectCreatedEvent($this->entity(['linkedEntityId' => '  ', 'averageRating' => 3])));

		$this->assertSame(['t-1', 't-2'], array_column($this->deferral->entries, 'uuid'));
		$this->assertSame([1.0, 5.0], array_column($this->deferral->entries, 'rating'));
	}//end testTheRatingScaleIncludesBothEnds()

	public function testTheDeferredWorkWritesTheRatingOnTheTicket(): void {
		$listener     = $this->listener();
		$this->stored = $this->entity(['title' => 'Login werkt niet'], 'sch-ticket');

		$listener->runDeferredWork(['uuid' => 't-1', 'rating' => 4.84]);

		$this->assertCount(1, $this->saved);
		$this->assertSame(4.8, $this->saved[0]['satisfaction']);
		$this->assertSame('Login werkt niet', $this->saved[0]['title']);
	}//end testTheDeferredWorkWritesTheRatingOnTheTicket()

	public function testAnUnchangedRatingOrAMissingTicketWritesNothing(): void {
		$listener     = $this->listener();
		$this->stored = $this->entity(['satisfaction' => 4.8], 'sch-ticket');
		$listener->runDeferredWork(['uuid' => 't-1', 'rating' => 4.8]);
		$this->stored = null;
		$listener->runDeferredWork(['uuid' => 't-1', 'rating' => 3]);
		$listener->runDeferredWork(['uuid' => 't-1', 'rating' => 'x']);
		$this->assertSame([], $this->saved);
	}//end testAnUnchangedRatingOrAMissingTicketWritesNothing()

	public function testALaterResponseReplacesTheRating(): void {
		$listener     = $this->listener();
		$this->stored = $this->entity(['satisfaction' => 4.8], 'sch-ticket');
		$listener->runDeferredWork(['uuid' => 't-1', 'rating' => 3]);
		$this->assertSame(3.0, $this->saved[0]['satisfaction']);
	}//end testALaterResponseReplacesTheRating()

	public function testTheDeferralJobKnowsTheHandler(): void {
		$this->assertSame(TicketSatisfactionListener::class, DeferredHandlers::MAP[TicketSatisfactionListener::HANDLER_KEY]);
	}//end testTheDeferralJobKnowsTheHandler()
}//end class
