<?php

/**
 * Behavioural tests for the ComplianceTemplates trait.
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

use OCA\Pipelinq\Service\Support\ComplianceTemplates;
use OCA\Pipelinq\Service\Support\PageCount;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

/**
 * Campaign templates: the compliance check, paging, creating and patching.
 */
#[CoversTrait(\OCA\Pipelinq\Service\Support\ComplianceTemplates::class)]
#[UsesClass(\OCA\Pipelinq\Service\Marketing\MailBlockRenderer::class)]
#[UsesClass(\OCA\Pipelinq\Service\ComplianceService::class)]
#[UsesTrait(\OCA\Pipelinq\Service\Support\PageCount::class)]
class ComplianceTemplatesTest extends TestCase {

	private const TOKEN = '{{unsubscribe_link}}';

	/**
	 * Build a host with an in-memory object service.
	 *
	 * @param array<int, array<string, mixed>> $rows   The stored templates.
	 * @param bool                             $broken Whether the object service throws.
	 * @param bool                             $absent Whether there is no object service.
	 *
	 * @return object The host; `saves` records every saveObject call.
	 */
	private function host(array $rows = [], bool $broken = false, bool $absent = false): object {
		return new class($rows, $broken, $absent) {
			use ComplianceTemplates;
			use PageCount;

			private const UNSUBSCRIBE_TOKEN = '{{unsubscribe_link}}';

			/** @var array<int, array<string, mixed>> */
			public array $saves = [];

			public object $appConfig;

			public object $logger;

			private ?object $objectService;

			/**
			 * @param array<int, array<string, mixed>> $rows   The stored templates.
			 * @param bool                             $broken Whether the service throws.
			 * @param bool                             $absent Whether there is no service.
			 */
			public function __construct(private array $rows, bool $broken, bool $absent) {
				$self = $this;
				$this->appConfig = new class() {
					public function getValueString(string $app, string $key, string $default = ''): string {
						return $default;
					}
				};
				$this->logger = new class() {
					public function info(string $message, array $context = []): void {
					}

					public function warning(string $message, array $context = []): void {
					}
				};
				$this->objectService = ($absent === true) ? null : new class($self, $rows, $broken) {
					public function __construct(private object $host, private array $rows, private bool $broken) {
					}

					public function findAll(array $config = []): array {
						if ($this->broken === true) {
							throw new \RuntimeException('down');
						}

						return $this->rows;
					}

					public function find(mixed ...$args): ?array {
						if ($this->broken === true) {
							throw new \RuntimeException('down');
						}

						foreach ($this->rows as $row) {
							if ($row['id'] === $args['id']) {
								return $row;
							}
						}

						return null;
					}

					public function saveObject(mixed ...$args): array {
						if ($this->broken === true) {
							throw new \RuntimeException('down');
						}

						$this->host->saves[] = ['object' => $args['object'], 'uuid' => $args['options']->uuid];
						return $args['object'] + ['id' => ($args['options']->uuid ?? 'new-1')];
					}
				};
			}

			/**
			 * @return object|null The fake object service.
			 */
			private function getObjectService(): ?object {
				return $this->objectService;
			}

			/**
			 * @return string The register slug.
			 */
			private function getRegisterSlug(): string {
				return 'reg';
			}

			/**
			 * @param mixed $value A row.
			 *
			 * @return array<string, mixed> The row as an array.
			 */
			private function toArray(mixed $value): array {
				return (is_array($value) === true) ? $value : [];
			}

			/**
			 * @param array<string, mixed> $payload A stored row.
			 *
			 * @return string Its id.
			 */
			private function extractId(array $payload): string {
				return (string)($payload['id'] ?? '');
			}
		};
	}

	/**
	 * A valid email template: the unsubscribe token and a footer with the sender address.
	 *
	 * @return array<string, string> The template.
	 */
	private function validEmail(): array {
		return ['bodyHtml' => '<p>Hi</p> ' . self::TOKEN, 'footerOverride' => 'Street 1, Utrecht'];
	}

	/**
	 * Only email templates are checked, and the token may sit in any body field.
	 *
	 * @return void
	 */
	public function testValidateTemplateChecksOnlyEmailAndAcceptsTokenInAnyBody(): void {
		$host = $this->host();

		$this->assertNull($host->validateTemplate(templateData: ['bodyHtml' => 'no token'], channel: 'sms'));
		$this->assertNull($host->validateTemplate(templateData: $this->validEmail(), channel: ' EMAIL '));
		$this->assertNull($host->validateTemplate(
			templateData: ['bodyText' => 'x ' . self::TOKEN, 'footerOverride' => 'addr'],
			channel: 'email'
		));
		$this->assertNull($host->validateTemplate(
			templateData: ['footerOverride' => 'addr ' . self::TOKEN],
			channel: 'email'
		));
	}

	/**
	 * An email without the token or without a footer address is refused with the reason.
	 *
	 * @return void
	 */
	public function testValidateTemplateRefusesMissingTokenAndMissingFooter(): void {
		$host = $this->host();

		$this->assertStringContainsString(
			self::TOKEN,
			$host->validateTemplate(templateData: ['bodyHtml' => 'x', 'footerOverride' => 'addr'], channel: 'email')
		);
		$this->assertStringContainsString(
			'physical address',
			$host->validateTemplate(templateData: ['bodyHtml' => self::TOKEN, 'footerOverride' => '  '], channel: 'email')
		);
	}

	/**
	 * The list is paged, and page and limit are kept in range.
	 *
	 * @return void
	 */
	public function testListTemplatesPagesAndClampsPageAndLimit(): void {
		$rows = array_map(static fn (int $i): array => ['id' => 't' . $i], range(1, 5));
		$host = $this->host($rows);

		$list = $host->listTemplates(page: 2, limit: 2);
		$this->assertSame(['t3', 't4'], array_column($list['data'], 'id'));
		$this->assertSame(['page' => 2, 'limit' => 2, 'total' => 5, 'pages' => 3], $list['pagination']);

		$clamped = $host->listTemplates(page: 0, limit: 500);
		$this->assertSame(1, $clamped['pagination']['page']);
		$this->assertSame(100, $clamped['pagination']['limit']);
		$this->assertCount(5, $clamped['data']);
	}

	/**
	 * A failing or missing store lists nothing.
	 *
	 * @return void
	 */
	public function testListTemplatesIsEmptyWhenStoreFailsOrIsMissing(): void {
		$this->assertSame([], $this->host([['id' => 'a']], broken: true)->listTemplates(page: 1, limit: 10)['data']);
		$this->assertSame(0, $this->host(absent: true)->listTemplates(page: 1, limit: 10)['pagination']['total']);
	}

	/**
	 * A template is found by id; an empty id, a missing row or a failing store answer null.
	 *
	 * @return void
	 */
	public function testGetTemplateByIdAnswersRowOrNull(): void {
		$host = $this->host([['id' => 'a', 'name' => 'Welcome']]);

		$this->assertSame('Welcome', $host->getTemplateById(templateId: 'a')['name']);
		$this->assertNull($host->getTemplateById(templateId: ''));
		$this->assertNull($host->getTemplateById(templateId: 'zzz'));
		$this->assertNull($this->host([['id' => 'a']], broken: true)->getTemplateById(templateId: 'a'));
		$this->assertNull($this->host(absent: true)->getTemplateById(templateId: 'a'));
	}

	/**
	 * Creating refuses a blank name, an unknown channel and a non-compliant email.
	 *
	 * @return void
	 */
	public function testCreateTemplateRefusals(): void {
		$host = $this->host();

		$this->assertSame(['error' => 'Invalid name'], $host->createTemplate(payload: ['name' => '  ', 'channel' => 'email'], createdByUid: 'u'));
		$this->assertSame(['error' => 'Invalid channel'], $host->createTemplate(payload: ['name' => 'A', 'channel' => 'fax'], createdByUid: 'u'));
		$this->assertStringContainsString(
			self::TOKEN,
			$host->createTemplate(payload: ['name' => 'A', 'channel' => 'email', 'bodyHtml' => 'x'], createdByUid: 'u')['error']
		);
		$this->assertSame([], $host->saves);
	}

	/**
	 * A valid template is saved with its owner, defaults and tidied article ids.
	 *
	 * @return void
	 */
	public function testCreateTemplateSavesOwnerFieldsAndDedupedArticleIds(): void {
		$host = $this->host();
		$payload = ['name' => 'Welcome', 'channel' => 'EMAIL', 'subject' => 'Hi', 'articleIds' => ['a', ' a ', '', 7, ['x'], 'b']]
			+ $this->validEmail();

		$result = $host->createTemplate(payload: $payload, createdByUid: 'jan');

		$saved = $host->saves[0]['object'];
		$this->assertSame('Welcome', $result['template']['name']);
		$this->assertSame('email', $saved['channel']);
		$this->assertSame('jan', $saved['createdBy']);
		$this->assertSame('Hi', $saved['subject']);
		$this->assertSame('html', $saved['editorMode']);
		$this->assertSame([], $saved['blocks']);
		$this->assertSame(['a', '7', 'b'], $saved['articleIds']);
		$this->assertSame($saved['createdAt'], $saved['updatedAt']);
		$this->assertNull($host->saves[0]['uuid']);
	}

	/**
	 * A store that cannot save makes the creation fail with a message.
	 *
	 * @return void
	 */
	public function testCreateTemplateReportsAFailedSave(): void {
		$payload = ['name' => 'Welcome', 'channel' => 'email'] + $this->validEmail();

		$this->assertSame(
			['error' => 'Could not create template'],
			$this->host(broken: true)->createTemplate(payload: $payload, createdByUid: 'jan')
		);
	}

	/**
	 * Patching changes only the editable string fields and keeps the rest.
	 *
	 * @return void
	 */
	public function testPatchTemplateChangesEditableStringFieldsOnly(): void {
		$stored = ['id' => 'a', 'name' => 'Old', 'channel' => 'email', 'createdBy' => 'jan', 'subject' => 'S'] + $this->validEmail();
		$host = $this->host([$stored]);

		$result = $host->patchTemplate(templateId: 'a', patch: ['name' => 'New', 'subject' => 42, 'createdBy' => 'evil', 'articleIds' => ['x', 'x']]);

		$saved = $host->saves[0]['object'];
		$this->assertSame('New', $result['template']['name']);
		$this->assertSame('S', $saved['subject']);
		$this->assertSame('jan', $saved['createdBy']);
		$this->assertSame(['x'], $saved['articleIds']);
		$this->assertSame('a', $host->saves[0]['uuid']);
		$this->assertArrayHasKey('updatedAt', $saved);
	}

	/**
	 * Patching a missing template, or one that would stop being compliant, is refused.
	 *
	 * @return void
	 */
	public function testPatchTemplateRefusesMissingAndNonCompliantResult(): void {
		$stored = ['id' => 'a', 'name' => 'Old', 'channel' => 'email'] + $this->validEmail();
		$host = $this->host([$stored]);

		$this->assertSame(['error' => 'Template not found'], $host->patchTemplate(templateId: 'zzz', patch: ['name' => 'x']));
		$this->assertStringContainsString(
			'physical address',
			$host->patchTemplate(templateId: 'a', patch: ['footerOverride' => ''])['error']
		);
		$this->assertSame([], $host->saves);
	}
}
