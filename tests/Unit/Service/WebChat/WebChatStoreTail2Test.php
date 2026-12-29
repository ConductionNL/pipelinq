<?php

/**
 * Tail coverage for WebChatStore: channel reads, and how failures of
 * OpenRegister's find / findAll / saveObject surface.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\WebChat
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\WebChat;

use LogicException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Service\WebChat\WebChatStore;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Throwable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Tail tests for WebChatStore.
 */
#[CoversClass(\OCA\Pipelinq\Service\WebChat\WebChatStore::class)]
#[UsesClass(\OCA\Pipelinq\Repair\Support\ReadsSchemaRows::class)]
#[UsesClass(\OCA\Pipelinq\Util\AnyPayloadToArray::class)]
#[UsesClass(\OCA\Pipelinq\Util\EntityPayload::class)]
#[UsesClass(\OCA\Pipelinq\Util\ObjectToPlainArray::class)]
#[UsesClass(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesClass(\OCA\Pipelinq\Util\PayloadToArray::class)]
#[UsesClass(\OCA\Pipelinq\Util\ConfiguredSchemaSlug::class)]
class WebChatStoreTail2Test extends TestCase {
	/**
	 * A store over a fake object service.
	 *
	 * @param Throwable|null            $failure What every call throws, or null.
	 * @param array<string, mixed>|null $found   What find answers.
	 * @param array<string, mixed>      $saved   What saveObject answers.
	 *
	 * @return WebChatStore
	 */
	private function store(?Throwable $failure=null, ?array $found=null, array $saved=[]): WebChatStore {
		$objects = new class($failure, $found, $saved) {
			/**
			 * @var list<array<int, mixed>>
			 */
			public array $calls = [];

			/**
			 * Constructor.
			 *
			 * @param Throwable|null            $failure What every call throws.
			 * @param array<string, mixed>|null $found   What find answers.
			 * @param array<string, mixed>      $saved   What saveObject answers.
			 */
			public function __construct(private ?Throwable $failure, private ?array $found, private array $saved) {
			}

			/**
			 * @param array<string, mixed> $config        The query.
			 * @param bool                 $_rbac         RBAC.
			 * @param bool                 $_multitenancy Multitenancy.
			 *
			 * @return list<array<string, mixed>>
			 */
			public function findAll(array $config=[], bool $_rbac=true, bool $_multitenancy=true): array {
				if ($this->failure !== null) {
					throw $this->failure;
				}
				return [];
			}

			/**
			 * @param string                 $id            The id.
			 * @param ObjectFindOptions|null $options       The options.
			 * @param bool                   $_rbac         RBAC.
			 * @param bool                   $_multitenancy Multitenancy.
			 *
			 * @return array<string, mixed>|null
			 */
			public function find(string $id, ?ObjectFindOptions $options=null, bool $_rbac=true, bool $_multitenancy=true): ?array {
				$this->calls[] = ['find', $id, $options?->schema, $_rbac];
				if ($this->failure !== null) {
					throw $this->failure;
				}
				return $this->found;
			}

			/**
			 * @param array<string, mixed> $object  The row.
			 * @param ObjectSaveOptions    $options The options.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options=new ObjectSaveOptions()): array {
				if ($this->failure !== null) {
					throw $this->failure;
				}
				return $this->saved;
			}
		};
		$this->objects = $objects;
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($objects);
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturn('');
		return new WebChatStore(container: $container, appConfig: $config);
	}//end store()

	/**
	 * The last fake object service built.
	 *
	 * @var object
	 */
	private object $objects;

	/**
	 * A channel is read by id from the channel schema, past RBAC.
	 *
	 * @return void
	 */
	public function testChannelIsReadPastRbacFromTheChannelSchema(): void {
		$store = $this->store(found: ['id' => 'ch-1', 'active' => true]);

		$this->assertSame(['id' => 'ch-1', 'active' => true], $store->channel(id: 'ch-1'));
		$this->assertSame([['find', 'ch-1', 'webChatChannel', false]], $this->objects->calls);
	}

	/**
	 * A RuntimeException from find propagates unchanged.
	 *
	 * @return void
	 */
	public function testFindRuntimeFailurePropagates(): void {
		$failure = new RuntimeException('or refused');
		$store = $this->store(failure: $failure);

		try {
			$store->conversation(id: 'conv-1');
			$this->fail('Expected RuntimeException');
		} catch (RuntimeException $e) {
			$this->assertSame($failure, $e);
		}
	}

	/**
	 * Any other failure of find reads as "no such row".
	 *
	 * @return void
	 */
	public function testFindOtherFailureReadsAsNoRow(): void {
		$store = $this->store(failure: new LogicException('not found'));

		$this->assertNull($store->readableConversation(id: 'conv-1'));
	}

	/**
	 * A non-runtime failure of findAll is wrapped in a RuntimeException.
	 *
	 * @return void
	 */
	public function testFindAllOtherFailureIsWrapped(): void {
		$cause = new LogicException('db gone');
		$store = $this->store(failure: $cause);

		try {
			$store->messages(conversationId: 'conv-1');
			$this->fail('Expected RuntimeException');
		} catch (RuntimeException $e) {
			$this->assertSame('The web chat rows could not be read: db gone', $e->getMessage());
			$this->assertSame($cause, $e->getPrevious());
		}
	}

	/**
	 * A RuntimeException from saveObject propagates unchanged.
	 *
	 * @return void
	 */
	public function testSaveRuntimeFailurePropagates(): void {
		$failure = new RuntimeException('validation failed');
		$store = $this->store(failure: $failure);

		try {
			$store->addMessage(message: ['body' => 'hi']);
			$this->fail('Expected RuntimeException');
		} catch (RuntimeException $e) {
			$this->assertSame($failure, $e);
		}
	}

	/**
	 * Any other failure of saveObject is wrapped in a RuntimeException.
	 *
	 * @return void
	 */
	public function testSaveOtherFailureIsWrapped(): void {
		$cause = new LogicException('disk full');
		$store = $this->store(failure: $cause);

		try {
			$store->saveConversation(conversation: ['status' => 'open'], id: 'conv-1');
			$this->fail('Expected RuntimeException');
		} catch (RuntimeException $e) {
			$this->assertSame('The web chat row could not be written: disk full', $e->getMessage());
			$this->assertSame($cause, $e->getPrevious());
		}
	}

	/**
	 * A saved row that comes back without an id gets the id it was written under.
	 *
	 * @return void
	 */
	public function testSavedRowWithoutIdGetsTheWrittenId(): void {
		$store = $this->store(saved: ['status' => 'closed']);

		$this->assertSame(['status' => 'closed', 'id' => 'conv-9'], $store->saveConversation(conversation: ['status' => 'closed'], id: 'conv-9'));
		$this->assertSame(['body' => 'x'], $this->store(saved: ['body' => 'x'])->addMessage(message: ['body' => 'x']));
	}
}
