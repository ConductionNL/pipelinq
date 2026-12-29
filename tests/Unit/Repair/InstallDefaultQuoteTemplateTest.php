<?php

/**
 * The default quote template is installed in filinq once, as the system, and an edited copy is kept.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Repair;

use Exception;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Repair\InstallDefaultQuoteTemplate;
use OCP\App\IAppManager;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * OpenRegister is faked as one in-memory store: findAll filters on the data
 * fields it is given, saveObject stores what it is handed, and both record
 * whether they ran as the system (RBAC off), as a repair step has no user.
 */
#[CoversClass(\OCA\Pipelinq\Repair\InstallDefaultQuoteTemplate::class)]
#[UsesClass(\OCA\Pipelinq\Support\FleetAppId::class)]
class InstallDefaultQuoteTemplateTest extends TestCase {

	/**
	 * The fake object service.
	 *
	 * @var object
	 */
	private object $objects;

	/**
	 * Set up an empty store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = new class {
			/**
			 * The stored objects with their register and schema.
			 *
			 * @var array<int, array{register: string, schema: string, data: array<string, mixed>}>
			 */
			public array $rows = [];

			/**
			 * Whether every call ran with RBAC off.
			 *
			 * @var bool
			 */
			public bool $asSystem = true;

			/**
			 * The error findAll throws instead of answering, if any.
			 *
			 * @var Exception|null
			 */
			public ?Exception $lookupError = null;

			/**
			 * Find the rows matching every filter.
			 *
			 * @param array<string, mixed> $config        The query.
			 * @param bool                 $_rbac         Whether RBAC applies.
			 * @param bool                 $_multitenancy Whether multitenancy applies.
			 *
			 * @return array<int, array<string, mixed>> The matches.
			 */
			public function findAll(array $config=[], bool $_rbac=true, bool $_multitenancy=true): array {
				$this->asSystem = ($this->asSystem && $_rbac === false);
				if ($this->lookupError !== null) {
					throw $this->lookupError;
				}

				$filters = $config['filters'];
				$found   = [];
				foreach ($this->rows as $row) {
					$fields = $row['data'] + ['register' => $row['register'], 'schema' => $row['schema']];
					if (array_intersect_assoc($filters, $fields) === $filters) {
						$found[] = $row['data'];
					}
				}

				return $found;
			}

			/**
			 * Store an object.
			 *
			 * @param array<string, mixed> $object        The object.
			 * @param ObjectSaveOptions    $options       Where it goes.
			 * @param bool                 $_rbac         Whether RBAC applies.
			 * @param bool                 $_multitenancy Whether multitenancy applies.
			 *
			 * @return array<string, mixed> The object.
			 */
			public function saveObject(array $object, ObjectSaveOptions $options, bool $_rbac=true, bool $_multitenancy=true): array {
				$this->asSystem = ($this->asSystem && $_rbac === false);
				$this->rows[]   = ['register' => $options->target->register, 'schema' => $options->target->schema, 'data' => $object];
				return $object;
			}
		};
	}//end setUp()

	/**
	 * The step on an app manager that reports filinq as given.
	 *
	 * @param bool $filinqInstalled Whether filinq is installed.
	 *
	 * @return InstallDefaultQuoteTemplate
	 */
	private function step(bool $filinqInstalled=true): InstallDefaultQuoteTemplate {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('isInstalled')->willReturnCallback(
			callback: static fn (string $app): bool => ($filinqInstalled === true && $app === 'filinq')
		);

		$objects   = $this->objects;
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			callback: static function (string $id) use ($objects): object {
				if ($id === 'OCA\OpenRegister\Service\ObjectService') {
					return $objects;
				}

				throw new RuntimeException('not registered: '.$id);
			}
		);

		return new InstallDefaultQuoteTemplate(appManager: $appManager, container: $container, logger: new NullLogger());
	}//end step()

	/**
	 * On a filinq without it, the template is created in the pipelinq namespace and published.
	 *
	 * @return void
	 */
	public function testInstallsTheTemplateOnceAsTheSystem(): void {
		$this->step()->run(output: $this->createMock(originalClassName: IOutput::class));

		$this->assertCount(expectedCount: 1, haystack: $this->objects->rows);
		$row = $this->objects->rows[0];
		$this->assertSame(expected: ['filinq', 'template'], actual: [$row['register'], $row['schema']]);
		$this->assertSame(expected: 'pipelinq', actual: $row['data']['namespace']);
		$this->assertSame(expected: 'quote-default', actual: $row['data']['slug']);
		$this->assertSame(expected: 'A4', actual: $row['data']['format']);
		// No status: filinq counts a template without one as published.
		$this->assertArrayNotHasKey(key: 'status', array: $row['data']);
		$this->assertTrue(condition: $this->objects->asSystem);

		$this->step()->run(output: $this->createMock(originalClassName: IOutput::class));
		$this->assertCount(expectedCount: 1, haystack: $this->objects->rows);
	}//end testInstallsTheTemplateOnceAsTheSystem()

	/**
	 * The install says so on the output once the template is written.
	 *
	 * @return void
	 */
	public function testTheInstallIsReportedOnTheOutput(): void {
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with('Installed the default quote template in filinq.');

		$this->step()->run(output: $output);
	}//end testTheInstallIsReportedOnTheOutput()

	/**
	 * A copy the administrator edited is left exactly as it is.
	 *
	 * @return void
	 */
	public function testKeepsAnEditedCopy(): void {
		$this->objects->rows[] = [
			'register' => 'filinq',
			'schema'   => 'template',
			'data'     => ['namespace' => 'pipelinq', 'slug' => 'quote-default', 'content' => '<p>Our own wording</p>'],
		];

		$this->step()->run(output: $this->createMock(originalClassName: IOutput::class));

		$this->assertCount(expectedCount: 1, haystack: $this->objects->rows);
		$this->assertSame(expected: '<p>Our own wording</p>', actual: $this->objects->rows[0]['data']['content']);
	}//end testKeepsAnEditedCopy()

	/**
	 * A lookup that fails for another reason than not-found creates nothing.
	 *
	 * @return void
	 */
	public function testALookupErrorCreatesNothing(): void {
		$this->objects->lookupError = new Exception('database is away', 500);

		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('warning')->with('Could not install the default quote template: database is away');
		$this->step()->run(output: $output);

		$this->assertSame(expected: [], actual: $this->objects->rows);
	}//end testALookupErrorCreatesNothing()

	/**
	 * Without filinq the step writes nothing.
	 *
	 * @return void
	 */
	public function testWithoutFilinqNothingIsWritten(): void {
		$this->step(filinqInstalled: false)->run(output: $this->createMock(originalClassName: IOutput::class));

		$this->assertSame(expected: [], actual: $this->objects->rows);
	}//end testWithoutFilinqNothingIsWritten()

	/**
	 * Without OpenRegister's object service the step warns and writes nothing;
	 * it names itself for the repair log.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterNothingIsWritten(): void {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('isInstalled')->willReturn(true);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('not registered'));
		$step = new InstallDefaultQuoteTemplate(appManager: $appManager, container: $container, logger: new NullLogger());

		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('warning')
			->with('OpenRegister is unavailable, so no default quote template was installed.');
		$step->run(output: $output);

		$this->assertSame(expected: [], actual: $this->objects->rows);
		$this->assertStringContainsString(needle: 'default quote template', haystack: $step->getName());
	}//end testWithoutOpenRegisterNothingIsWritten()

	/**
	 * The shipped template reads the data Versturen hands filinq and is sandbox-safe.
	 *
	 * @return void
	 */
	public function testTheShippedTemplateReadsTheQuoteData(): void {
		$template = $this->step()->template();

		$this->assertSame(expected: 'quote-default', actual: $template['slug']);
		$this->assertSame(expected: 'pipelinq', actual: $template['namespace']);
		$needles = [
			'quote.number',
			'quote.version',
			'quote.adviser',
			'quote.validUntil',
			'totals.totalInclVat',
			'instalments',
			'paymentTermText',
			'sender.iban',
			'{PAGENO}',
			'<pagebreak',
		];
		foreach ($needles as $needle) {
			$this->assertStringContainsString(needle: $needle, haystack: $template['content']);
		}

		// The tags filinq's Twig sandbox allows (TemplateRenderer::ALLOWED_TAGS).
		preg_match_all('/\{%-?\s*(\w+)/', $template['content'], $tags);
		$allowed = [
			'if',
			'elseif',
			'else',
			'endif',
			'for',
			'endfor',
			'set',
			'block',
			'endblock',
			'extends',
			'include',
			'macro',
			'endmacro',
			'spaceless',
			'apply',
			'autoescape',
		];
		$this->assertSame(expected: [], actual: array_values(array_diff(array_unique($tags[1]), $allowed)));
	}//end testTheShippedTemplateReadsTheQuoteData()
}//end class
