<?php

/**
 * The BI export withholds contacts shielded from third parties.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Export
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-006-03
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Export;

use OCA\OpenRegister\Service\ObjectService;
use OCA\Pipelinq\Service\Export\ExportDataService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\ThirdPartyTransferGuard;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * A contact export asks the guard which contacts may leave, unless the destination
 * is the municipality's own system; other schemas are not checked.
 *
 * @covers \OCA\Pipelinq\Service\Export\ExportDataService
 * @uses   \OCA\Pipelinq\Service\Export\AbstractExportService
 * @uses   \OCA\Pipelinq\Service\Export\SchemaExtractRun
 * @uses   \OCA\Pipelinq\Service\Export\ExportSchemaFields
 * @uses   \OCA\Pipelinq\Util\CastingPayloadToArray
 * @uses   \OCA\Pipelinq\Util\EntityPayload
 * @uses   \OCA\Pipelinq\Util\SerialisedPayload
 * @uses   \OCA\Pipelinq\Util\ObjectToPlainArray
 * @uses   \OCA\Pipelinq\Util\AnyPayloadToArray
 * @uses   \OCA\Pipelinq\Util\NullablePayloadToArray
 * @uses   \OCA\Pipelinq\Util\OptionalPayloadToArray
 * @uses   \OCA\Pipelinq\Util\PayloadToArray
 * @uses   \OCA\Pipelinq\Util\SerialisedToArray
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-006-03
 */
class ExportWithholdsShieldedContactsTest extends TestCase {

	/**
	 * The stored rows.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const ROWS = [['id' => 'c-0'], ['id' => 'c-1'], ['id' => 'c-2']];

	/** @var ThirdPartyTransferGuard&MockObject */
	private ThirdPartyTransferGuard $guard;

	/**
	 * Wire the guard mock.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->guard = $this->createMock(ThirdPartyTransferGuard::class);
	}//end setUp()

	/**
	 * A contact export to an external destination drops the contacts the guard refuses.
	 *
	 * @return void
	 */
	public function testAContactExportWithholdsTheRefusedContacts(): void {
		$this->guard->expects(self::once())->method('transferable')
			->with(self::ROWS, ThirdPartyTransferGuard::SINK_BI_EXPORT)
			->willReturn([['id' => 'c-0'], ['id' => 'c-2']]);

		$file = $this->service()->extractSchema(job: ['format' => 'jsonl'], schemaSlug: 'contact');

		self::assertSame(2, $file['rows']);
		self::assertStringNotContainsString('c-1', $file['contents']);
	}//end testAContactExportWithholdsTheRefusedContacts()

	/**
	 * A destination flagged as the municipality's own system exports every contact without asking the guard.
	 *
	 * @return void
	 */
	public function testTheOwnSystemIsExempt(): void {
		$this->guard->expects(self::never())->method('transferable');

		$file = $this->service()->extractSchema(job: ['format' => 'jsonl', 'destinationOwnSystem' => true], schemaSlug: 'contact');

		self::assertSame(3, $file['rows']);
	}//end testTheOwnSystemIsExempt()

	/**
	 * Another schema is exported without asking the guard.
	 *
	 * @return void
	 */
	public function testAnotherSchemaIsNotChecked(): void {
		$this->guard->expects(self::never())->method('transferable');

		self::assertSame(3, $this->service()->extractSchema(job: ['format' => 'jsonl'], schemaSlug: 'lead')['rows']);
	}//end testAnotherSchemaIsNotChecked()

	/**
	 * A service over the fixed rows, whose container serves the guard.
	 *
	 * @return ExportDataService
	 */
	private function service(): ExportDataService {
		$store = new class(self::ROWS) extends ObjectService {
			/**
			 * @param array<int, array<string, mixed>> $rows The stored rows.
			 */
			public function __construct(private array $rows) {
			}

			/**
			 * @param array<string, mixed> $config        The query configuration.
			 * @param bool                 $_rbac         Whether to enforce RBAC checks.
			 * @param bool                 $_multitenancy Whether to enforce tenant scoping.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
				return array_slice($this->rows, (int)($config['offset'] ?? 0), (int)($config['limit'] ?? 0));
			}
		};

		$config = ['register' => 'reg-1', 'lead_schema' => 'sch-lead', 'contact_schema' => 'sch-contact'];
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): object => $id === ThirdPartyTransferGuard::class ? $this->guard : throw new RuntimeException('not served: '.$id)
		);

		return new ExportDataService(container: $container, appConfig: $appConfig, objectService: $store, registerResolver: new RegisterResolverService(appConfig: $appConfig));
	}//end service()
}//end class
