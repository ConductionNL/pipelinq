<?php

/**
 * The default quote template is installed in filinq once and an edited copy is kept.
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
 * @spec openspec/changes/quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Repair;

use Exception;
use OCA\Pipelinq\Repair\InstallDefaultQuoteTemplate;
use OCA\Pipelinq\Service\SystemServiceAccount;
use OCP\App\IAppManager;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * filinq is faked as one in-memory template store with filinq's own answers:
 * createTemplate stores a draft, publishTemplate publishes it, and the slug
 * resolver throws a 404 when the namespace has no such slug.
 *
 * @covers \OCA\Pipelinq\Repair\InstallDefaultQuoteTemplate
 */
class InstallDefaultQuoteTemplateTest extends TestCase {

	/**
	 * The fake filinq store.
	 *
	 * @var object
	 */
	private object $filinq;

	/**
	 * How many operations the step handed the system account.
	 *
	 * @var int
	 */
	private int $accountRuns = 0;

	/**
	 * How many templates were written inside those operations.
	 *
	 * @var int
	 */
	private int $writesInAccount = 0;

	/**
	 * Set up an empty filinq.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->filinq = new class {
			/**
			 * The templates by id.
			 *
			 * @var array<string, array<string, mixed>>
			 */
			public array $rows = [];

			/**
			 * The error the resolver throws instead of answering, if any.
			 *
			 * @var Exception|null
			 */
			public ?Exception $lookupError = null;

			/**
			 * Store a draft.
			 *
			 * @param array<string, mixed> $data The template.
			 *
			 * @return array<string, mixed> The stored template.
			 */
			public function createTemplate(array $data): array {
				$id = 'tpl-'.(count($this->rows) + 1);
				$this->rows[$id] = $data + ['id' => $id, 'status' => 'draft'];
				return $this->rows[$id];
			}

			/**
			 * Publish a template.
			 *
			 * @param string $id The template id.
			 *
			 * @return array<string, mixed> The template.
			 */
			public function publishTemplate(string $id): array {
				$this->rows[$id]['status'] = 'published';
				return $this->rows[$id];
			}

			/**
			 * Find by namespace and slug, as filinq's TemplateSlugResolver.
			 *
			 * @param string $namespace The namespace.
			 * @param string $slug      The slug.
			 *
			 * @return array<string, mixed> The template.
			 *
			 * @throws Exception 404 when there is none.
			 */
			public function resolve(string $namespace, string $slug): array {
				if ($this->lookupError !== null) {
					throw $this->lookupError;
				}

				foreach ($this->rows as $row) {
					if (($row['namespace'] ?? '') === $namespace && ($row['slug'] ?? '') === $slug) {
						return $row;
					}
				}

				throw new Exception('No template found', 404);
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

		$filinq    = $this->filinq;
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			callback: static function (string $id) use ($filinq): object {
				if (in_array($id, ['OCA\Filinq\Service\TemplateService', 'OCA\Filinq\Service\TemplateSlugResolver'], true) === true) {
					return $filinq;
				}

				throw new RuntimeException('not registered: '.$id);
			}
		);

		// The writes run through the system account (occ runs without a user); the fake counts the
		// operations it was handed and runs them.
		$account = $this->createMock(originalClassName: SystemServiceAccount::class);
		$account->method('runAsCurrentOrSystem')->willReturnCallback(
			callback: function (callable $operation): mixed {
				$this->accountRuns++;
				$before = count($this->filinq->rows);
				$result = $operation();
				$this->writesInAccount += (count($this->filinq->rows) - $before);
				return $result;
			}
		);

		return new InstallDefaultQuoteTemplate(appManager: $appManager, container: $container, logger: new NullLogger(), account: $account);
	}//end step()

	/**
	 * On a filinq without it, the template is created in the pipelinq namespace and published.
	 *
	 * @return void
	 */
	public function testInstallsAndPublishesTheTemplateOnce(): void {
		$this->step()->run(output: $this->createMock(originalClassName: IOutput::class));

		$this->assertCount(expectedCount: 1, haystack: $this->filinq->rows);
		$row = array_values($this->filinq->rows)[0];
		$this->assertSame(expected: 'pipelinq', actual: $row['namespace']);
		$this->assertSame(expected: 'quote-default', actual: $row['slug']);
		$this->assertSame(expected: 'published', actual: $row['status']);
		$this->assertSame(expected: 'A4', actual: $row['format']);

		$this->step()->run(output: $this->createMock(originalClassName: IOutput::class));
		$this->assertCount(expectedCount: 1, haystack: $this->filinq->rows);
	}//end testInstallsAndPublishesTheTemplateOnce()

	/**
	 * The lookup and the write run as pipelinq's system account: `occ app:enable` has no user,
	 * and OpenRegister refuses filinq's create for Anonymous.
	 *
	 * @return void
	 */
	public function testWritesRunThroughTheSystemAccount(): void {
		$this->step()->run(output: $this->createMock(originalClassName: IOutput::class));

		$this->assertSame(expected: 1, actual: $this->accountRuns);
		$this->assertSame(expected: 1, actual: $this->writesInAccount);
	}//end testWritesRunThroughTheSystemAccount()

	/**
	 * A copy the administrator edited is left exactly as it is.
	 *
	 * @return void
	 */
	public function testKeepsAnEditedCopy(): void {
		$this->filinq->rows['mine'] = [
			'id'        => 'mine',
			'namespace' => 'pipelinq',
			'slug'      => 'quote-default',
			'content'   => '<p>Our own wording</p>',
			'status'    => 'published',
		];

		$this->step()->run(output: $this->createMock(originalClassName: IOutput::class));

		$this->assertSame(expected: ['mine'], actual: array_keys($this->filinq->rows));
		$this->assertSame(expected: '<p>Our own wording</p>', actual: $this->filinq->rows['mine']['content']);
	}//end testKeepsAnEditedCopy()

	/**
	 * A lookup that fails for another reason than not-found creates nothing.
	 *
	 * @return void
	 */
	public function testALookupErrorCreatesNothing(): void {
		$this->filinq->lookupError = new Exception('database is away', 500);

		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('warning');
		$this->step()->run(output: $output);

		$this->assertSame(expected: [], actual: $this->filinq->rows);
	}//end testALookupErrorCreatesNothing()

	/**
	 * Without filinq the step writes nothing.
	 *
	 * @return void
	 */
	public function testWithoutFilinqNothingIsWritten(): void {
		$this->step(filinqInstalled: false)->run(output: $this->createMock(originalClassName: IOutput::class));

		$this->assertSame(expected: [], actual: $this->filinq->rows);
	}//end testWithoutFilinqNothingIsWritten()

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
