<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Listener\QuoteAcceptedLeadValueListener;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A quote the client accepted sets its lead's value to the quote subtotal
 * (product-catalog-quoting, Accept quote updates lead).
 */
#[CoversClass(\OCA\Pipelinq\Listener\QuoteAcceptedLeadValueListener::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ContainerObjectFind::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ContainerObjectSave::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ResolvesRegister::class)]
class QuoteAcceptedLeadValueListenerTest extends TestCase {

	/**
	 * The ObjectService stand-in of the last listener() call.
	 *
	 * @var object
	 */
	private object $objects;

	/**
	 * The listener, with the register r, the quote schema s-quote, the lead
	 * schema s-lead and a lead store holding $lead under lead-1.
	 *
	 * @param array<string, mixed>|null $lead The stored lead, or null.
	 *
	 * @return QuoteAcceptedLeadValueListener The listener.
	 */
	private function listener(?array $lead): QuoteAcceptedLeadValueListener {
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ['register' => 'r', 'salesQuote_schema' => 's-quote', 'lead_schema' => 's-lead'][$key] ?? $default
		);
		$found = null;
		if ($lead !== null) {
			$found = new ObjectEntity();
			$found->setUuid('lead-1');
			$found->setObject($lead);
		}

		$this->objects = new class($found) {
			/**
			 * The saveObject() calls.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $saves = [];

			/**
			 * Constructor.
			 *
			 * @param ObjectEntity|null $found What find() returns.
			 */
			public function __construct(private ?ObjectEntity $found) {
			}//end __construct()

			/**
			 * Answer a find.
			 *
			 * @param string                 $id      The uuid.
			 * @param ObjectFindOptions|null $options The options.
			 *
			 * @return ObjectEntity|null
			 */
			public function find(string $id, ?ObjectFindOptions $options = null): ?ObjectEntity {
				return ($id === 'lead-1' && $options?->schema === 's-lead') ? $this->found : null;
			}//end find()

			/**
			 * Record a save.
			 *
			 * @param array             $object  The data.
			 * @param ObjectSaveOptions $options The options.
			 *
			 * @return void
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions()): void {
				$this->saves[] = ['object' => $object, 'schema' => $options->target->schema, 'uuid' => $options->uuid];
			}//end saveObject()
		};
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturn($this->objects);
		return new QuoteAcceptedLeadValueListener($config, $container, $this->createStub(LoggerInterface::class));
	}//end listener()

	/**
	 * An object of a schema.
	 *
	 * @param string               $schema The schema id.
	 * @param array<string, mixed> $data   The object's data.
	 *
	 * @return ObjectEntity The entity.
	 */
	private function entity(string $schema, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('q-1');
		$entity->setSchema($schema);
		$entity->setObject($data);
		return $entity;
	}//end entity()

	/**
	 * Update a quote and return the lead saves.
	 *
	 * @param array<string, mixed>      $new    The quote as saved.
	 * @param array<string, mixed>      $old    The quote as it was.
	 * @param array<string, mixed>|null $lead   The stored lead.
	 * @param string                    $schema The schema id.
	 *
	 * @return array<int, array<string, mixed>> The saves.
	 */
	private function update(array $new, array $old, ?array $lead = ['title' => 'Gemeente ABC deal', 'value' => 1000], string $schema = 's-quote'): array {
		$this->listener($lead)->handle(new ObjectUpdatedEvent($this->entity($schema, $new), $this->entity($schema, $old)));
		return $this->objects->saves;
	}//end update()

	/**
	 * Sent to accepted: the lead is worth the subtotal, excluding VAT.
	 *
	 * @return void
	 */
	public function testAnAcceptedQuoteSetsTheLeadValue(): void {
		$saves = $this->update(['status' => 'accepted', 'lead' => 'lead-1', 'subtotal' => 24500, 'total' => 29645], ['status' => 'sent']);

		$this->assertCount(1, $saves);
		$this->assertSame('lead-1', $saves[0]['uuid']);
		$this->assertSame('s-lead', $saves[0]['schema']);
		$this->assertSame('Gemeente ABC deal', $saves[0]['object']['title']);
		$this->assertSame(24500.0, $saves[0]['object']['value']);
	}//end testAnAcceptedQuoteSetsTheLeadValue()

	/**
	 * A lead reference given as an object is followed too.
	 *
	 * @return void
	 */
	public function testALeadReferenceObjectIsFollowed(): void {
		$saves = $this->update(['status' => 'accepted', 'lead' => ['id' => 'lead-1'], 'subtotal' => '99.5'], ['status' => 'sent']);

		$this->assertSame(99.5, $saves[0]['object']['value']);
	}//end testALeadReferenceObjectIsFollowed()

	/**
	 * Nothing is written when the lead already holds the subtotal, has gone,
	 * or the quote has no lead or no subtotal.
	 *
	 * @return void
	 */
	public function testNothingToWrite(): void {
		$this->assertSame([], $this->update(['status' => 'accepted', 'lead' => 'lead-1', 'subtotal' => 1000], ['status' => 'sent']));
		$this->assertSame([], $this->update(['status' => 'accepted', 'lead' => 'lead-1', 'subtotal' => 10], ['status' => 'sent'], null));
		$this->assertSame([], $this->update(['status' => 'accepted', 'subtotal' => 10], ['status' => 'sent']));
		$this->assertSame([], $this->update(['status' => 'accepted', 'lead' => 'lead-1'], ['status' => 'sent']));
	}//end testNothingToWrite()

	/**
	 * Only the move into accepted counts; other schemas and events are ignored.
	 *
	 * @return void
	 */
	public function testOtherWritesChangeNothing(): void {
		$quote = ['lead' => 'lead-1', 'subtotal' => 50];
		$this->assertSame([], $this->update(['status' => 'accepted'] + $quote, ['status' => 'accepted']));
		$this->assertSame([], $this->update(['status' => 'sent'] + $quote, ['status' => 'draft']));
		$this->assertSame([], $this->update(['status' => 'rejected'] + $quote, ['status' => 'sent']));
		$this->assertSame([], $this->update(['status' => 'accepted'] + $quote, ['status' => 'sent'], ['value' => 1], 's-lead'));

		$this->listener(['value' => 1])->handle(new ObjectCreatedEvent($this->entity('s-quote', ['status' => 'accepted'] + $quote)));
		$this->assertSame([], $this->objects->saves);
	}//end testOtherWritesChangeNothing()
}//end class
