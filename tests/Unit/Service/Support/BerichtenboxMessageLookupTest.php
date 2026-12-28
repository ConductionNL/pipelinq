<?php

/**
 * Unit tests for the BerichtenboxMessageLookup trait: which Berichtenbox messages are dispatchable, unread or templated.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Helper of the Berichtenbox service, the Berichtenbox spec carries the scenarios.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Service\Berichtenbox\CaseStatusMessage;
use OCA\Pipelinq\Service\Berichtenbox\MessageOptions;
use OCA\Pipelinq\Service\Support\BerichtenboxMessageLookup;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The lookups of queued, unread and templated Berichtenbox messages.
 */
class BerichtenboxMessageLookupTest extends TestCase {

	/**
	 * An app config answering the given values by key.
	 *
	 * @param array<string, string> $values The values.
	 *
	 * @return IAppConfig The config.
	 */
	private function config(array $values): IAppConfig {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($values[$key] ?? $default)
		);

		return $config;
	}

	/**
	 * A config with the register and the message and template schemas set.
	 *
	 * @return IAppConfig The config.
	 */
	private function fullConfig(): IAppConfig {
		return $this->config(['register' => 'reg', 'berichtenboxMessage_schema' => 'message', 'berichtenboxTemplate_schema' => 'template']);
	}

	/**
	 * A host of the trait over the collaborators.
	 *
	 * @param IAppConfig             $config  The app config.
	 * @param ObjectServiceInterface $objects The object service.
	 * @param LoggerInterface        $logger  The logger.
	 *
	 * @return object The host with public wrappers of the trait's methods.
	 */
	private function host(IAppConfig $config, ObjectServiceInterface $objects, LoggerInterface $logger): object {
		return new class ($config, $objects, $logger) {
			use BerichtenboxMessageLookup;

			public function __construct(
				private IAppConfig $appConfig,
				private ObjectServiceInterface $objects,
				private LoggerInterface $logger,
			) {
			}

			private function getObjectService(): ObjectServiceInterface {
				return $this->objects;
			}

			private function registerResolver(): RegisterResolverServiceInterface {
				$register = $this->appConfig->getValueString('pipelinq', 'register', '');

				return new class ($register) implements RegisterResolverServiceInterface {
					public function __construct(private string $register) {
					}

					public function resolve(string $logicalName = 'default'): string {
						return $this->register;
					}
				};
			}

			private function toArray(mixed $object): ?array {
				if ($object instanceof ObjectEntityInterface) {
					return $object->getObject();
				}

				return is_array($object) ? $object : null;
			}

			private function messageConfig(): array {
				$register = $this->appConfig->getValueString('pipelinq', 'register', '');
				$schema = $this->appConfig->getValueString('pipelinq', 'berichtenboxMessage_schema', '');
				if ($register === '' || $schema === '') {
					throw new RuntimeException('not configured');
				}

				return [$register, $schema];
			}

			public function dispatchable(int $limit): array {
				return $this->findDispatchableMessages($limit);
			}

			public function unreadSent(): array {
				return $this->findUnreadSentMessages();
			}

			public function byLogiusId(string $id): ?array {
				return $this->findMessageByLogiusId($id);
			}

			public function byUuid(string $uuid): ?array {
				return $this->findMessageByUuid($uuid);
			}

			public function template(CaseStatusMessage $message, MessageOptions $options): ?array {
				return $this->findTemplate($message, $options);
			}

			public function fallback(): array {
				return $this->fallbackTemplate();
			}
		};
	}

	/**
	 * Queued messages are listed when their retry time has passed, is unset or cannot be read, and not while it lies ahead.
	 *
	 * @return void
	 */
	public function testQueuedMessagesAreDispatchableOnceTheirRetryTimeHasPassed(): void {
		$future = gmdate('Y-m-d\TH:i:s\Z', (time() + 3600));
		$past = gmdate('Y-m-d\TH:i:s\Z', (time() - 3600));
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('findAll')->with(
			['filters' => ['register' => 'reg', 'schema' => 'message', 'deliveryStatus' => 'queued'], 'limit' => 25]
		)->willReturn([
			['id' => 'unset'],
			['id' => 'past', 'nextRetryAt' => $past],
			['id' => 'future', 'nextRetryAt' => $future],
			['id' => 'garbage', 'nextRetryAt' => 'not a date'],
			'not an array',
		]);

		$rows = $this->host($this->fullConfig(), $objects, $this->createMock(LoggerInterface::class))->dispatchable(25);

		$this->assertSame(['unset', 'past', 'garbage'], array_column($rows, 'id'));
	}

	/**
	 * A failing lookup is logged as a warning and nothing is dispatchable.
	 *
	 * @return void
	 */
	public function testAFailingLookupIsLoggedAndYieldsNothingToDispatch(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willThrowException(new RuntimeException('db down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('BerichtenboxService findDispatchable failed.', ['exception' => 'db down']);

		$this->assertSame([], $this->host($this->fullConfig(), $objects, $logger)->dispatchable(10));
	}

	/**
	 * Of the sent messages only the ones with no read time are unread.
	 *
	 * @return void
	 */
	public function testOnlySentMessagesWithoutAReadTimeAreUnread(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('findAll')->with(
			['filters' => ['register' => 'reg', 'schema' => 'message', 'deliveryStatus' => 'sent']]
		)->willReturn([
			['id' => 'a'],
			['id' => 'b', 'readAt' => '2026-12-01T10:00:00Z'],
			['id' => 'c', 'readAt' => ''],
		]);

		$rows = $this->host($this->fullConfig(), $objects, $this->createMock(LoggerInterface::class))->unreadSent();

		$this->assertSame(['a', 'c'], array_column($rows, 'id'));
	}

	/**
	 * A message is found by the id Logius gave it, asking for one row; a failing or empty lookup finds none.
	 *
	 * @return void
	 */
	public function testAMessageIsFoundByItsLogiusId(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->exactly(3))->method('findAll')->willReturnOnConsecutiveCalls(
			[['id' => 'm-1', 'logiusMessageId' => 'L-1']],
			[],
			$this->throwException(new RuntimeException('down'))
		);
		$host = $this->host($this->fullConfig(), $objects, $this->createMock(LoggerInterface::class));

		$this->assertSame('m-1', $host->byLogiusId('L-1')['id']);
		$this->assertNull($host->byLogiusId('L-2'));
		$this->assertNull($host->byLogiusId('L-3'));
	}

	/**
	 * A message is found by uuid in the message register and schema; a missing or failing read has none.
	 *
	 * @return void
	 */
	public function testAMessageIsFoundByItsUuid(): void {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getObject')->willReturn(['id' => 'u-1']);
		$seen = [];
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->exactly(3))->method('find')->willReturnCallback(
			function (string $id, $options) use ($entity, &$seen) {
				$seen[] = [$options->register, $options->schema];
				if ($id === 'gone') {
					throw new RuntimeException('not found');
				}

				return ($id === 'u-1') ? $entity : null;
			}
		);
		$host = $this->host($this->fullConfig(), $objects, $this->createMock(LoggerInterface::class));

		$this->assertSame(['id' => 'u-1'], $host->byUuid('u-1'));
		$this->assertNull($host->byUuid('none'));
		$this->assertNull($host->byUuid('gone'));
		$this->assertSame(array_fill(0, 3, ['reg', 'message']), $seen);
	}

	/**
	 * The template is looked up by case type, status and language; without them in the options the case type is empty and the language nl.
	 *
	 * @return void
	 */
	public function testTheTemplateIsLookedUpByCaseTypeStatusAndLanguage(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('findAll')->with(
			['filters' => ['register' => 'reg', 'schema' => 'template', 'caseType' => 'bouw', 'status' => 'afgerond', 'language' => 'en'], 'limit' => 1]
		)->willReturn([['id' => 't-1']]);
		$host = $this->host($this->fullConfig(), $objects, $this->createMock(LoggerInterface::class));

		$template = $host->template(
			new CaseStatusMessage(caseId: 'Z-1', interactionId: null, status: 'afgerond', bsn: '999993653'),
			new MessageOptions(extraVariables: ['caseType' => 'bouw', 'language' => 'en'])
		);

		$this->assertSame('t-1', $template['id']);
	}

	/**
	 * Without a template schema nothing is asked; a failing or empty lookup has no template.
	 *
	 * @return void
	 */
	public function testNoTemplateSchemaOrNoMatchHasNoTemplate(): void {
		$message = new CaseStatusMessage(caseId: 'Z-1', interactionId: null, status: 'afgerond', bsn: '999993653');
		$options = new MessageOptions();
		$never = $this->createMock(ObjectServiceInterface::class);
		$never->expects($this->never())->method('findAll');
		$this->assertNull($this->host($this->config(['register' => 'reg']), $never, $this->createMock(LoggerInterface::class))->template($message, $options));

		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->exactly(2))->method('findAll')->willReturnOnConsecutiveCalls([], $this->throwException(new RuntimeException('down')));
		$host = $this->host($this->fullConfig(), $objects, $this->createMock(LoggerInterface::class));
		$this->assertNull($host->template($message, $options));
		$this->assertNull($host->template($message, $options));
	}

	/**
	 * The fallback template carries the case id, status and municipality placeholders and needs no deep link.
	 *
	 * @return void
	 */
	public function testTheFallbackTemplateCarriesTheStatusPlaceholders(): void {
		$template = $this->host($this->fullConfig(), $this->createMock(ObjectServiceInterface::class), $this->createMock(LoggerInterface::class))->fallback();

		$this->assertSame('fallback', $template['id']);
		$this->assertStringContainsString('{{zaakId}}', $template['subject']);
		foreach (['{{zaakId}}', '{{status}}', '{{gemeente}}'] as $placeholder) {
			$this->assertStringContainsString($placeholder, $template['body']);
		}

		$this->assertFalse($template['requiresDeepLink']);
	}
}
