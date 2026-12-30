<?php

/**
 * Activation refusals of a loyalty programme (REQ-LOY-001-02, REQ-LOY-001-03).
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/loyalty-program/spec.md#requirement-programme-activation-req-loy-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Pipelinq\Service\Lifecycle\SchemaLifecycleGraph;
use OCA\Pipelinq\Service\LoyaltyProgrammeService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A draft programme that fails a business guard is refused with the spec's
 * message, and nothing is saved, so its status stays draft.
 *
 * @spec openspec/specs/loyalty-program/spec.md#requirement-programme-activation-req-loy-001
 */
class LoyaltyProgrammeActivationRefusalTest extends TestCase {

	/**
	 * The rows saved through the object service.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * A service over one draft programme and the given rule and option counts.
	 *
	 * @param array<string, mixed> $programme The stored programme.
	 * @param int                  $rules     How many points rules the programme has.
	 * @param int                  $options   How many redemption options the programme has.
	 *
	 * @return LoyaltyProgrammeService
	 */
	private function service(array $programme, int $rules, int $options): LoyaltyProgrammeService {
		$entity = new ObjectEntity();
		$entity->setUuid('prog-1');
		$entity->setObject($programme);

		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('find')->willReturn($entity);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config = []) use ($rules, $options): array {
				$count = 0;
				if (($config['filters']['schema'] ?? '') === 'pointsRule') {
					$count = $rules;
				}

				if (($config['filters']['schema'] ?? '') === 'redemptionOption') {
					$count = $options;
				}

				return array_fill(0, $count, ['id' => 'x']);
			}
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object) use ($entity): ObjectEntity {
				$this->saved[] = $object;
				return $entity;
			}
		);

		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => [
				'register' => 'pipelinq',
				'loyaltyProgramme_schema' => 'loyaltyProgramme',
				'pointsRule_schema' => 'pointsRule',
				'redemptionOption_schema' => 'redemptionOption',
			][$key] ?? $default
		);

		return new LoyaltyProgrammeService(
			appConfig: $config,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			objectService: $objects,
			lifecycleGraph: new SchemaLifecycleGraph(settingsDir: __DIR__.'/../../../lib/Settings'),
			registerResolver: new RegisterResolverService(appConfig: $config),
		);
	}//end service()

	/**
	 * Activate and answer the refusal message; fail when activation goes through.
	 *
	 * @param LoyaltyProgrammeService $service The service.
	 *
	 * @return string
	 */
	private function refusal(LoyaltyProgrammeService $service): string {
		try {
			$service->activate(programmeId: 'prog-1', activatedBy: 'admin');
		} catch (RuntimeException $e) {
			return $e->getMessage();
		}

		$this->fail(message: 'The activation went through.');
	}//end refusal()

	/**
	 * REQ-LOY-001-02: a draft programme without points rules is refused with
	 * "Cannot activate: no points rules configured" and is not saved, so its
	 * status stays draft.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#requirement-programme-activation-req-loy-001
	 */
	public function testAProgrammeWithoutRulesIsRefusedAndStaysDraft(): void {
		$message = $this->refusal(service: $this->service(programme: ['status' => 'draft'], rules: 0, options: 1));

		$this->assertSame(expected: 'Cannot activate: no points rules configured', actual: $message);
		$this->assertSame(expected: [], actual: $this->saved);
	}//end testAProgrammeWithoutRulesIsRefusedAndStaysDraft()

	/**
	 * REQ-LOY-001-03: an end date before the start date is refused with
	 * "Cannot activate: einddatum must be after startdatum" and nothing is saved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#requirement-programme-activation-req-loy-001
	 */
	public function testAnEndDateBeforeTheStartDateIsRefused(): void {
		$programme = ['status' => 'draft', 'startDate' => '2026-06-01', 'endDate' => '2026-01-01'];

		$message = $this->refusal(service: $this->service(programme: $programme, rules: 1, options: 1));

		$this->assertSame(expected: 'Cannot activate: einddatum must be after startdatum', actual: $message);
		$this->assertSame(expected: [], actual: $this->saved);
	}//end testAnEndDateBeforeTheStartDateIsRefused()

	/**
	 * A programme with a points rule, a redemption option and a consistent date
	 * range activates: it is saved as active and the activation is logged with
	 * the programme and who triggered it.
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#req-loy-001-01
	 *
	 * @return void
	 */
	public function testAValidProgrammeIsSavedAsActive(): void {
		$programme = ['status' => 'draft', 'startDate' => '2026-01-01', 'endDate' => '2026-12-31'];
		$service   = $this->service(programme: $programme, rules: 1, options: 1);

		$this->assertSame(expected: [], actual: $service->validateForActivation(programmeId: 'prog-1'));

		$service->activate(programmeId: 'prog-1', activatedBy: 'admin');

		$this->assertCount(expectedCount: 1, haystack: $this->saved);
		$this->assertSame(expected: 'active', actual: $this->saved[0]['status'] ?? ($this->saved[0]['object']['status'] ?? null));
	}//end testAValidProgrammeIsSavedAsActive()
}//end class
