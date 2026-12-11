<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Pipelinq\Listener\RelationshipEndsGuard;
use OCA\Pipelinq\Service\Relationship\RelationshipTypes;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A relationship to itself, or with ends of the wrong kind, is refused.
 *
 * @spec openspec/specs/contact-relationship-mapping/spec.md
 */
#[CoversClass(RelationshipEndsGuard::class)]
#[CoversClass(RelationshipTypes::class)]
class RelationshipEndsGuardTest extends TestCase {

	/**
	 * A guard reading clients from the given uuid => type map.
	 *
	 * @param array<string, string> $clients Client uuid => `person`|`organization`.
	 *
	 * @return RelationshipEndsGuard
	 */
	private function guard(array $clients = []): RelationshipEndsGuard {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(
			function (...$args) use ($clients) {
				$id = (string) ($args['id'] ?? $args[0]);
				if (isset($clients[$id]) === false) {
					throw new \RuntimeException('not found');
				}

				$client = new ObjectEntity();
				$client->setObject(['id' => $id, 'type' => $clients[$id]]);
				return $client;
			}
		);

		return new RelationshipEndsGuard(
			types: new RelationshipTypes(),
			objectService: $objects,
			appConfig: $this->createConfiguredMock(IAppConfig::class, ['getValueString' => '9']),
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end guard()

	/**
	 * A relationship row in schema 9.
	 *
	 * @param array<string, mixed> $data The row.
	 *
	 * @return ObjectEntity
	 */
	private function object(array $data, string $schema = '9'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setSchema($schema);
		$object->setObject($data);
		return $object;
	}//end object()

	/**
	 * A party related to itself is refused, naming toContact.
	 *
	 * @return void
	 */
	public function testASelfRelationshipIsRefused(): void {
		$event = new ObjectCreatingEvent($this->object(['fromContact' => 'a', 'toContact' => 'a', 'type' => 'Eigenaar van']));

		$this->guard()->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame('toContact', $event->getErrors()['end']);
	}//end testASelfRelationshipIsRefused()

	/**
	 * An organisation cannot be somebody's ouder: refused naming fromContact.
	 *
	 * @return void
	 */
	public function testAnOrganisationCannotBeAnOuder(): void {
		$event = new ObjectUpdatingEvent(newObject: $this->object([
			'fromContact' => 'org', 'fromType' => 'client',
			'toContact' => 'sophie', 'toType' => 'contact', 'type' => 'ouder',
		]));

		$this->guard(['org' => 'organization'])->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame('fromContact', $event->getErrors()['end']);
		$this->assertStringContainsString('a person at fromContact, not an organisation', $event->getErrors()['message']);
	}//end testAnOrganisationCannotBeAnOuder()

	/**
	 * Two persons as moederorganisatie are refused; the modified data counts.
	 *
	 * @return void
	 */
	public function testTheModifiedDataIsWhatIsChecked(): void {
		$event = new ObjectCreatingEvent($this->object(['fromContact' => 'p1', 'toContact' => 'p2', 'type' => 'collega']));
		$event->setModifiedData(['type' => 'moederorganisatie']);

		$this->guard()->handle($event);

		$this->assertTrue($event->isPropagationStopped());
	}//end testTheModifiedDataIsWhatIsChecked()

	/**
	 * A werkgever pair is accepted in either direction, and a person client is a person.
	 *
	 * @return void
	 */
	public function testMatchingEndsPass(): void {
		$guard = $this->guard(['acme' => 'organization', 'henk' => 'person']);
		$rows  = [
			['fromContact' => 'acme', 'fromType' => 'client', 'toContact' => 'jan', 'toType' => 'contact', 'type' => 'werkgever'],
			['fromContact' => 'jan', 'fromType' => 'contact', 'toContact' => 'acme', 'toType' => 'client', 'type' => 'werkgever'],
			['fromContact' => 'henk', 'fromType' => 'client', 'toContact' => 'jan', 'toType' => 'contact', 'type' => 'partner'],
		];
		foreach ($rows as $row) {
			$this->assertNull($guard->refusalFor($row), json_encode($row));
		}
	}//end testMatchingEndsPass()

	/**
	 * Unknown types, lead ends, unreadable clients and other schemas are left alone.
	 *
	 * @return void
	 */
	public function testWhatCannotBeJudgedPasses(): void {
		$guard = $this->guard();
		$this->assertNull($guard->refusalFor(['fromContact' => 'x', 'fromType' => 'client', 'toContact' => 'y', 'toType' => 'client', 'type' => 'Notaris van']));
		$this->assertNull($guard->refusalFor(['fromContact' => 'lead', 'fromType' => 'lead', 'toContact' => 'c', 'toType' => 'contact', 'type' => 'kind']));
		$this->assertNull($guard->refusalFor(['fromContact' => 'gone', 'fromType' => 'client', 'toContact' => 'c', 'toType' => 'contact', 'type' => 'ouder']));

		$event = new ObjectCreatingEvent($this->object(['fromContact' => 'a', 'toContact' => 'a'], schema: '4'));
		$guard->handle($event);
		$this->assertFalse($event->isPropagationStopped());
	}//end testWhatCannotBeJudgedPasses()

	/**
	 * A relationship in the relationship schema whose ends fit is written untouched.
	 *
	 * @return void
	 */
	public function testAFittingRelationshipInTheSchemaIsNotStopped(): void {
		$event = new ObjectCreatingEvent($this->object(['fromContact' => 'p1', 'toContact' => 'p2', 'type' => 'collega']));

		$this->guard()->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame([], $event->getErrors());
	}//end testAFittingRelationshipInTheSchemaIsNotStopped()

	/**
	 * When the from end has the declared kind, the wrong end is toContact.
	 *
	 * @return void
	 */
	public function testAWrongToEndIsNamed(): void {
		$refusal = $this->guard(['acme' => 'organization'])->refusalFor([
			'fromContact' => 'acme', 'fromType' => 'client',
			'toContact' => 'jan', 'toType' => 'contact', 'type' => 'moederorganisatie',
		]);

		$this->assertSame('toContact', $refusal['end']);
		$this->assertStringContainsString('at toContact, not a person', $refusal['message']);
	}//end testAWrongToEndIsNamed()

	/**
	 * A client end the store does not return (null) cannot be judged, so the relationship passes.
	 *
	 * @return void
	 */
	public function testAClientEndTheStoreDoesNotReturnPasses(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('find')->willReturn(null);
		$guard = new RelationshipEndsGuard(
			types: new RelationshipTypes(),
			objectService: $objects,
			appConfig: $this->createConfiguredMock(IAppConfig::class, ['getValueString' => '9']),
			logger: $this->createMock(LoggerInterface::class),
		);

		$this->assertNull(
			$guard->refusalFor(['fromContact' => 'ghost', 'fromType' => 'client', 'toContact' => 'c', 'toType' => 'contact', 'type' => 'ouder'])
		);
	}//end testAClientEndTheStoreDoesNotReturnPasses()
}//end class
