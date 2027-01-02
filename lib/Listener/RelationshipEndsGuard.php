<?php

/**
 * Pipelinq RelationshipEndsGuard.
 *
 * Refuses a relationship that points a party at itself, or whose ends are not
 * the party kinds its type accepts (an organisation as somebody's ouder, a
 * person as a moederorganisatie). It runs on every write path that reaches
 * OpenRegister, so the form, the API, an import and an example set all meet
 * the same rule. A refusal is a 422 naming the end.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\Relationship\RelationshipTypes;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Refuses a self-relationship and ends that do not match the type's kinds.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/contact-relationship-mapping/spec.md#requirement-relationship-ends-match-their-type-and-are-read-from-either-side-v1
 */
class RelationshipEndsGuard implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param RelationshipTypes      $types         The shipped types and their end kinds.
	 * @param ObjectServiceInterface $objectService Reads a client end to learn its kind.
	 * @param IAppConfig             $appConfig     The relationship schema id.
	 * @param LoggerInterface        $logger        Logs an end that could not be read.
	 */
	public function __construct(
		private readonly RelationshipTypes $types,
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Refuse the write when the relationship's ends are wrong.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contact-relationship-mapping/spec.md#requirement-relationship-ends-match-their-type-and-are-read-from-either-side-v1
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent) {
			$this->refuseWhenWrong(event: $event, object: $event->getObject());
			return;
		}

		if ($event instanceof ObjectUpdatingEvent) {
			$this->refuseWhenWrong(event: $event, object: $event->getNewObject());
		}
	}//end handle()

	/**
	 * Set the refusal on the event when the relationship's ends are wrong.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The event.
	 * @param ObjectEntityInterface                   $object The object being written.
	 *
	 * @return void
	 */
	private function refuseWhenWrong(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntityInterface $object): void {
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'relationship_schema', '');
		if ($schema === '' || (string) $object->getSchema() !== $schema) {
			return;
		}

		$refusal = $this->refusalFor(data: array_merge($object->getObject(), $event->getModifiedData()));
		if ($refusal === null) {
			return;
		}

		$event->setErrors($refusal);
		$event->stopPropagation();
	}//end refuseWhenWrong()

	/**
	 * Why a relationship may not be stored, or null when it may.
	 *
	 * @param array<string, mixed> $data The relationship as it will be stored.
	 *
	 * @return array<string, string>|null `message` and the `end` it names.
	 *
	 * @spec openspec/specs/contact-relationship-mapping/spec.md#requirement-relationship-ends-match-their-type-and-are-read-from-either-side-v1
	 */
	public function refusalFor(array $data): ?array {
		$from = (string) ($data['fromContact'] ?? '');
		$to   = (string) ($data['toContact'] ?? '');
		if ($from !== '' && $from === $to) {
			return ['message' => 'A party cannot hold a relationship to itself.', 'end' => 'toContact'];
		}

		$declared = $this->types->endKinds(type: (string) ($data['type'] ?? ''));
		if ($declared === null) {
			return null;
		}

		$actual = [
			'from' => $this->kindOf(id: $from, entityType: (string) ($data['fromType'] ?? 'contact')),
			'to' => $this->kindOf(id: $to, entityType: (string) ($data['toType'] ?? 'contact')),
		];
		if ($actual['from'] === null || $actual['to'] === null) {
			return null;
		}

		return $this->kindRefusal(type: (string) $data['type'], declared: $declared, actual: $actual);
	}//end refusalFor()

	/**
	 * The refusal for ends of the wrong kind, or null when they fit.
	 *
	 * The two ends are compared as a pair rather than in order: the contact
	 * page writes a relationship from the page's party, and that page reads its
	 * type as the other party's role, so a werkgever arrives in either
	 * direction. A type whose ends are the same kind is checked exactly.
	 *
	 * @param string                       $type     The relationship type.
	 * @param array{from: string, to: string} $declared The kinds the type accepts.
	 * @param array{from: string, to: string} $actual   The kinds of the stored ends.
	 *
	 * @return array<string, string>|null
	 */
	private function kindRefusal(string $type, array $declared, array $actual): ?array {
		if ($this->sameKindPair(declared: $declared, actual: $actual) === true) {
			return null;
		}

		$end = $this->wrongEnd(declared: $declared, actual: $actual);

		return [
			'message' => $this->kindMessage(type: $type, declared: $declared, actual: $actual, end: $end),
			'end'     => $end,
		];
	}//end kindRefusal()

	/**
	 * The refusal sentence naming the end whose kind is wrong.
	 *
	 * @param string $type     The relationship type.
	 * @param array  $declared The kinds the type declares.
	 * @param array  $actual   The kinds the contacts have.
	 * @param string $end      The end that is wrong.
	 *
	 * @return string The message.
	 */
	private function kindMessage(string $type, array $declared, array $actual, string $end): string {
		$side = 'to';
		if ($end === 'fromContact') {
			$side = 'from';
		}

		return sprintf(
			'A "%s" relationship needs %s at %s, not %s.',
			$type,
			$this->kindName(kind: $declared[$side]),
			$end,
			$this->kindName(kind: $actual[$side])
		);
	}//end kindMessage()

	/**
	 * Whether the stored ends are the declared kinds, in either order.
	 *
	 * @param array{from: string, to: string} $declared The kinds the type accepts.
	 * @param array{from: string, to: string} $actual   The kinds of the stored ends.
	 *
	 * @return bool True when the two pairs hold the same kinds.
	 */
	private function sameKindPair(array $declared, array $actual): bool {
		$wanted = [$declared['from'], $declared['to']];
		$given  = [$actual['from'], $actual['to']];
		sort($wanted);
		sort($given);

		return $wanted === $given;
	}//end sameKindPair()

	/**
	 * The end that holds the wrong kind: the contact the relationship is read from, or the one it points to.
	 *
	 * @param array{from: string, to: string} $declared The kinds the type accepts.
	 * @param array{from: string, to: string} $actual   The kinds of the stored ends.
	 *
	 * @return string `fromContact` or `toContact`.
	 */
	private function wrongEnd(array $declared, array $actual): string {
		if ($actual['from'] === $declared['from']) {
			return 'toContact';
		}

		return 'fromContact';
	}//end wrongEnd()

	/**
	 * The kind of one end: a contact is a person, a client says what it is.
	 *
	 * @param string $id         The end's uuid.
	 * @param string $entityType `contact`, `client`, or another entity (a lead).
	 *
	 * @return string|null The kind, or null when it is not a party or cannot be read.
	 */
	private function kindOf(string $id, string $entityType): ?string {
		if ($entityType === 'contact') {
			return RelationshipTypes::PERSON;
		}

		if ($entityType !== 'client' || $id === '') {
			return null;
		}

		$client = $this->readClient(id: $id);
		if ($client === null) {
			return null;
		}

		if (($client['type'] ?? 'person') === 'organization') {
			return RelationshipTypes::ORGANIZATION;
		}

		return RelationshipTypes::PERSON;
	}//end kindOf()

	/**
	 * Read a client end as an array, or null when it cannot be read (logged).
	 *
	 * @param string $id The end's uuid.
	 *
	 * @return array<string, mixed>|null
	 */
	private function readClient(string $id): ?array {
		try {
			$client = $this->objectService->find(id: $id)?->jsonSerialize();
		} catch (Throwable $e) {
			$this->logger->debug('RelationshipEndsGuard: a client end could not be read', ['uuid' => $id, 'exception' => $e->getMessage()]);

			return null;
		}

		if (is_array($client) === false) {
			return null;
		}

		return $client;
	}//end readClient()

	/**
	 * A kind as a reader says it.
	 *
	 * @param string $kind The identity shape.
	 *
	 * @return string
	 */
	private function kindName(string $kind): string {
		if ($kind === RelationshipTypes::ORGANIZATION) {
			return 'an organisation';
		}

		return 'a person';
	}//end kindName()
}//end class
