<?php

/**
 * The update-path listeners build their working services only for the objects they act on.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Pipelinq\Kernel\Contracts\SchemaMapServiceInterface;
use OCA\Pipelinq\Listener\BerichtenboxZaakStatusListener;
use OCA\Pipelinq\Listener\ContactErasedListener;
use OCA\Pipelinq\Listener\EventCancelledListener;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * These listeners run on every object update (and delete) of every app; the
 * Berichtenbox delivery chain, the event mail services and the consent
 * integration are resolved only when the listener has work to do.
 */
#[CoversClass(\OCA\Pipelinq\Listener\BerichtenboxZaakStatusListener::class)]
#[CoversClass(\OCA\Pipelinq\Listener\EventCancelledListener::class)]
#[CoversClass(\OCA\Pipelinq\Listener\ContactErasedListener::class)]
class UpdateListenersResolveOnMatchTest extends TestCase {
	/**
	 * A container that must never be asked for anything.
	 *
	 * @return ContainerInterface
	 */
	private function untouchedContainer(): ContainerInterface {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->expects($this->never())->method('get');
		return $container;
	}//end untouchedContainer()

	/**
	 * App config answering the given keys, the default for the rest.
	 *
	 * @param array<string, string> $values Key to value.
	 *
	 * @return IAppConfig
	 */
	private function config(array $values): IAppConfig {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($values[$key] ?? $default)
		);
		return $config;
	}//end config()

	/**
	 * An entity on a schema with data.
	 *
	 * @param string               $schema The schema id.
	 * @param array<string, mixed> $data   The data.
	 *
	 * @return ObjectEntity
	 */
	private static function entity(string $schema, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('o-1');
		$entity->setSchema($schema);
		$entity->setObject($data);
		return $entity;
	}//end entity()

	/**
	 * An update event of one object on a schema.
	 *
	 * @param string               $schema The schema id.
	 * @param array<string, mixed> $was    The data before.
	 * @param array<string, mixed> $now    The data after.
	 *
	 * @return ObjectUpdatedEvent
	 */
	private static function update(string $schema, array $was, array $now): ObjectUpdatedEvent {
		return new ObjectUpdatedEvent(
			newObject: self::entity(schema: $schema, data: $now),
			oldObject: self::entity(schema: $schema, data: $was)
		);
	}//end update()

	/**
	 * An update of another schema, and a case update that is not a trigger
	 * status change, build neither the Berichtenbox bridge nor the ticket resolver.
	 *
	 * @return void
	 */
	public function testBerichtenboxBuildsNothingForOtherUpdates(): void {
		$listener = new BerichtenboxZaakStatusListener(
			appConfig: $this->config(values: ['zaak_schema' => 'sch-case']),
			container: $this->untouchedContainer(),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);

		$listener->handle(event: self::update(schema: 'sch-other', was: ['status' => 'received'], now: ['status' => 'handled']));
		$listener->handle(event: self::update(schema: 'sch-case', was: ['status' => 'received'], now: ['status' => 'received', 'title' => 'x']));
		$listener->handle(event: self::update(schema: 'sch-case', was: ['status' => 'received'], now: ['status' => 'draft']));
	}//end testBerichtenboxBuildsNothingForOtherUpdates()

	/**
	 * Updates of other objects, and the cancellation itself (which only defers
	 * a job), build neither the registration nor the mail service.
	 *
	 * @return void
	 */
	public function testEventCancelledBuildsNothingOutsideTheDeferredRun(): void {
		$deferral = new RecordingDeferralService();
		$listener = new EventCancelledListener(
			container: $this->untouchedContainer(),
			appConfig: $this->config(values: ['campaignEvent_schema' => 'sch-event']),
			deferral: $deferral,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);

		$listener->handle(event: self::update(schema: 'sch-other', was: ['signupStatus' => 'open'], now: ['signupStatus' => 'cancelled']));
		$listener->handle(event: self::update(schema: 'sch-event', was: ['signupStatus' => 'open'], now: ['signupStatus' => 'cancelled']));
		$listener->runDeferredWork(entry: []);

		$this->assertCount(expectedCount: 1, haystack: $deferral->entries);
	}//end testEventCancelledBuildsNothingOutsideTheDeferredRun()

	/**
	 * An ordinary update, and an erased object that is not a contact or
	 * client, build no consent integration.
	 *
	 * @return void
	 */
	public function testContactErasedBuildsNothingForOtherObjects(): void {
		$schemaMap = $this->createMock(originalClassName: SchemaMapServiceInterface::class);
		$schemaMap->method('resolveEntityType')->willReturnMap([['17', 'contact'], ['99', 'lead']]);
		$listener = new ContactErasedListener(container: $this->untouchedContainer(), schemaMap: $schemaMap);

		$listener->handle(event: self::update(schema: '17', was: ['name' => 'J.'], now: ['name' => 'Jan']));
		$listener->handle(event: new ObjectDeletedEvent(object: self::entity(schema: '99', data: [])));

		$this->addToAssertionCount(count: 1);
	}//end testContactErasedBuildsNothingForOtherObjects()
}//end class
