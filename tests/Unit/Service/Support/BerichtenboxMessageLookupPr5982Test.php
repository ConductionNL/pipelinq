<?php

/**
 * Behavioural tests for the BerichtenboxMessageLookup trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Berichtenbox\CaseStatusMessage;
use OCA\Pipelinq\Service\Berichtenbox\MessageOptions;
use OCA\Pipelinq\Service\Support\BerichtenboxMessageLookup;
use PHPUnit\Framework\TestCase;

/**
 * Which stored Berichtenbox messages are dispatchable or unread, how one is
 * found by id, and which template answers a status message.
 *
 * @covers \OCA\Pipelinq\Service\Support\BerichtenboxMessageLookup
 */
class BerichtenboxMessageLookupPr5982Test extends TestCase {

	/**
	 * Build a host with a fake config, logger and object service.
	 *
	 * @param array<string, string> $config The app config by key.
	 * @param mixed                 $rows   What findAll answers (rows or an Exception).
	 * @param mixed                 $one    What find answers (a row or an Exception).
	 *
	 * @return object The host; `queries` and `warnings` record what happened.
	 */
	private function host(array $config, mixed $rows = [], mixed $one = null): object {
		return new class($config, $rows, $one) {
			use BerichtenboxMessageLookup;

			/** @var array<int, array<string, mixed>> */
			public array $queries = [];

			/** @var array<int, string> */
			public array $warnings = [];

			public object $appConfig;

			public object $logger;

			private object $objectService;

			/**
			 * @param array<string, string> $config The config.
			 * @param mixed                 $rows   The findAll answer.
			 * @param mixed                 $one    The find answer.
			 */
			public function __construct(array $config, mixed $rows, mixed $one) {
				$self = $this;
				$this->appConfig = new class($config) {
					public function __construct(private array $config) {
					}

					public function getValueString(string $app, string $key, string $default = ''): string {
						return ($this->config[$key] ?? $default);
					}
				};
				$this->logger = new class($self) {
					public function __construct(private object $host) {
					}

					public function warning(string $message, array $context = []): void {
						$this->host->warnings[] = $message;
					}
				};
				$this->objectService = new class($self, $rows, $one) {
					public function __construct(private object $host, private mixed $rows, private mixed $one) {
					}

					public function findAll(array $config = []): mixed {
						$this->host->queries[] = $config;
						if ($this->rows instanceof \Throwable) {
							throw $this->rows;
						}

						return $this->rows;
					}

					public function find(mixed ...$args): mixed {
						if ($this->one instanceof \Throwable) {
							throw $this->one;
						}

						return $this->one;
					}
				};
			}

			/**
			 * @return object The fake object service.
			 */
			private function getObjectService(): object {
				return $this->objectService;
			}

			/**
			 * @return array{0: string, 1: string} Register and message schema.
			 */
			private function messageConfig(): array {
				return ['reg', 'msg'];
			}

			/**
			 * @param mixed $object A row.
			 *
			 * @return array<string, mixed>|null The row as an array.
			 */
			private function toArray(mixed $object): ?array {
				return is_array($object) === true ? $object : null;
			}

			/**
			 * Call any private trait method.
			 *
			 * @param string            $name The method.
			 * @param array<int, mixed> $args The arguments.
			 *
			 * @return mixed What it answers.
			 */
			public function call(string $name, array $args = []): mixed {
				return $this->$name(...$args);
			}
		};
	}

	/**
	 * Only queued messages whose retry time has passed or is absent are dispatchable.
	 *
	 * @return void
	 */
	public function testDispatchableMessagesSkipThoseWaitingForARetry(): void {
		$rows = [
			['id' => 'fresh'],
			['id' => 'due', 'nextRetryAt' => '2000-01-01T00:00:00+00:00'],
			['id' => 'waiting', 'nextRetryAt' => '2999-01-01T00:00:00+00:00'],
			['id' => 'blank', 'nextRetryAt' => ''],
			['id' => 'garbage', 'nextRetryAt' => 'not a date'],
		];
		$host = $this->host(['register' => 'r', 'berichtenboxMessage_schema' => 's'], $rows);

		$ids = array_column($host->call('findDispatchableMessages', [25]), 'id');

		$this->assertSame(['fresh', 'due', 'blank', 'garbage'], $ids);
		$this->assertSame(
			['filters' => ['register' => 'reg', 'schema' => 'msg', 'deliveryStatus' => 'queued'], 'limit' => 25],
			$host->queries[0]
		);
	}

	/**
	 * A failing search is logged and answers no messages.
	 *
	 * @return void
	 */
	public function testDispatchableSearchFailureIsLoggedAndEmpty(): void {
		$host = $this->host([], new \RuntimeException('down'));

		$this->assertSame([], $host->call('findDispatchableMessages', [10]));
		$this->assertSame(['BerichtenboxService findDispatchable failed.'], $host->warnings);
	}

	/**
	 * Sent messages without a read time are unread; a read time takes a message out.
	 *
	 * @return void
	 */
	public function testUnreadSentMessagesAreThoseWithoutReadAt(): void {
		$rows = [
			['id' => 'a'],
			['id' => 'b', 'readAt' => '2026-12-01T10:00:00+00:00'],
			['id' => 'c', 'readAt' => ''],
		];
		$host = $this->host([], $rows);

		$this->assertSame(['a', 'c'], array_column($host->call('findUnreadSentMessages'), 'id'));
		$this->assertSame('sent', $host->queries[0]['filters']['deliveryStatus']);
	}

	/**
	 * A message is found by its Logius id, and a failing or empty search answers null.
	 *
	 * @return void
	 */
	public function testFindByLogiusIdAnswersFirstRowOrNull(): void {
		$found = $this->host([], [['id' => 'x', 'logiusMessageId' => 'L1']]);
		$this->assertSame('x', $found->call('findMessageByLogiusId', ['L1'])['id']);
		$this->assertSame(
			['register' => 'reg', 'schema' => 'msg', 'logiusMessageId' => 'L1'],
			$found->queries[0]['filters']
		);
		$this->assertSame(1, $found->queries[0]['limit']);

		$this->assertNull($this->host([], [])->call('findMessageByLogiusId', ['L1']));
		$this->assertNull($this->host([], new \RuntimeException('down'))->call('findMessageByLogiusId', ['L1']));
	}

	/**
	 * A message is found by uuid; a missing or failing read answers null.
	 *
	 * @return void
	 */
	public function testFindByUuidAnswersRowOrNull(): void {
		$this->assertSame(['id' => 'u1'], $this->host([], [], ['id' => 'u1'])->call('findMessageByUuid', ['u1']));
		$this->assertNull($this->host([], [], null)->call('findMessageByUuid', ['u1']));
		$this->assertNull($this->host([], [], new \RuntimeException('down'))->call('findMessageByUuid', ['u1']));
	}

	/**
	 * The template is searched by case type, status and language in the configured scope.
	 *
	 * @return void
	 */
	public function testFindTemplateFiltersByCaseTypeStatusAndLanguage(): void {
		$host = $this->host(
			['register' => 'r', 'berichtenboxTemplate_schema' => 'tpl'],
			[['id' => 'tpl-1']]
		);
		$message = new CaseStatusMessage(caseId: 'z1', interactionId: null, status: 'afgerond', bsn: '999999990');
		$options = new MessageOptions(extraVariables: ['caseType' => 'vergunning', 'language' => 'en']);

		$this->assertSame('tpl-1', $host->call('findTemplate', [$message, $options])['id']);
		$this->assertSame(
			['register' => 'r', 'schema' => 'tpl', 'caseType' => 'vergunning', 'status' => 'afgerond', 'language' => 'en'],
			$host->queries[0]['filters']
		);
	}

	/**
	 * Without a template scope nothing is searched, and a failing search answers null.
	 *
	 * @return void
	 */
	public function testFindTemplateIsNullWithoutScopeOrOnFailure(): void {
		$message = new CaseStatusMessage(caseId: 'z1', interactionId: null, status: 'afgerond', bsn: '999999990');
		$options = new MessageOptions();

		$none = $this->host(['register' => 'r']);
		$this->assertNull($none->call('findTemplate', [$message, $options]));
		$this->assertSame([], $none->queries);

		$failing = $this->host(['register' => 'r', 'berichtenboxTemplate_schema' => 'tpl'], new \RuntimeException('down'));
		$this->assertNull($failing->call('findTemplate', [$message, $options]));
	}

	/**
	 * The fallback template names the case, the status and the municipality.
	 *
	 * @return void
	 */
	public function testFallbackTemplateCarriesItsPlaceholders(): void {
		$template = $this->host([])->call('fallbackTemplate');

		$this->assertSame('fallback', $template['id']);
		$this->assertFalse($template['requiresDeepLink']);
		$this->assertStringContainsString('{{zaakId}}', $template['subject']);
		foreach (['{{zaakId}}', '{{status}}', '{{gemeente}}'] as $placeholder) {
			$this->assertStringContainsString($placeholder, $template['body']);
		}
	}
}
