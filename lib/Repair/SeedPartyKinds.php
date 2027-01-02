<?php

/**
 * Pipelinq SeedPartyKinds.
 *
 * Seeds the party kinds the fleet already uses, so nothing loses its meaning
 * when the registry lands. Without them the picker offers an empty list on
 * every record, which looks exactly like a record type that accepts no party.
 *
 * Idempotent, by code: a kind whose code is already declared is left untouched,
 * including one an administrator has since edited or set inactive. The step
 * seeds; it does not enforce.
 *
 * @category Repair
 * @package  OCA\Pipelinq\Repair
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/party-kind-registry/spec.md#requirement-pipelinq-shall-hold-the-vocabulary-of-party-kinds-req-pkr-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\PartyKindRegistryServiceInterface;
use OCA\Pipelinq\Util\ResolvesRegister;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Repair step: seed the party kinds the fleet already uses.
 *
 * @spec openspec/specs/party-kind-registry/spec.md#requirement-pipelinq-shall-hold-the-vocabulary-of-party-kinds-req-pkr-001
 */
class SeedPartyKinds implements IRepairStep {
	use ResolvesRegister;
	/**
	 * The kinds every Dutch municipal file already uses in practice.
	 *
	 * `melder` takes identity shape `none` deliberately: a person reporting a
	 * broken street light needs no account of any kind. Making such a party
	 * notifiable is the notification dialect's, not this step's.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const KINDS = [
		[
			'code' => 'aanvrager',
			'label' => 'Aanvrager',
			'description' => 'The person or organisation the work is done for.',
			'identityShapes' => ['naturalPerson', 'organization'],
			'maxPerRecord' => 1,
			'active' => true,
		],
		[
			'code' => 'gemachtigde',
			'label' => 'Gemachtigde',
			'description' => 'Somebody acting on the aanvrager\'s behalf.',
			'identityShapes' => ['naturalPerson', 'organization'],
			'maxPerRecord' => 1,
			'active' => true,
		],
		[
			'code' => 'belanghebbende',
			'label' => 'Belanghebbende',
			'description' => 'Somebody whose interest is touched by the outcome. As many as there are.',
			'identityShapes' => ['naturalPerson', 'organization'],
			'maxPerRecord' => 0,
			'active' => true,
		],
		[
			'code' => 'melder',
			'label' => 'Melder',
			'description' => 'Whoever reported it. Needs no account of any kind.',
			'identityShapes' => ['none', 'naturalPerson', 'organization'],
			'maxPerRecord' => 0,
			'active' => true,
		],
		[
			'code' => 'contactpersoon',
			'label' => 'Contactpersoon',
			'description' => 'The person to reach about this record.',
			'identityShapes' => ['naturalPerson'],
			'maxPerRecord' => 0,
			'active' => true,
		],
		[
			'code' => 'burger',
			'label' => 'Burger',
			'description' => 'A resident the organisation serves: what kind of party a client is.',
			'identityShapes' => ['naturalPerson'],
			'maxPerRecord' => 0,
			'active' => true,
		],
		[
			'code' => 'bedrijf',
			'label' => 'Bedrijf',
			'description' => 'A business the organisation serves: what kind of party a client is.',
			'identityShapes' => ['organization'],
			'maxPerRecord' => 0,
			'active' => true,
		],
	];

	/**
	 * The record type under which a client's own kind is chosen. The client
	 * form offers the kinds this acceptance names; an administrator adds a
	 * kind to the vocabulary and to this acceptance, and no release is needed.
	 *
	 * @var string
	 */
	public const CLIENT_KIND_RECORD_TYPE = 'pipelinq:client:kind';

	/**
	 * The kinds a client is offered until an administrator changes the acceptance.
	 *
	 * @var array<int, string>
	 */
	private const CLIENT_KINDS = ['burger', 'bedrijf'];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config, holding the schema ids.
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param PartyKindRegistryServiceInterface $registry Reads the kinds already declared.
	 * @param LoggerInterface $logger PSR logger.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private ObjectServiceInterface $objectService,
		private PartyKindRegistryServiceInterface $registry,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Get the repair step name.
	 *
	 * @return string Name.
	 *
	 * @spec openspec/specs/party-kind-registry/spec.md#requirement-pipelinq-shall-hold-the-vocabulary-of-party-kinds-req-pkr-001
	 */
	#[Override]
	public function getName(): string {
		return 'Seed the party kinds the fleet already uses';
	}//end getName()

	/**
	 * The kinds this run would write, given the codes already declared.
	 *
	 * Separated from the write so idempotence is testable without a store.
	 *
	 * @param array<int, string> $existingCodes The codes already declared.
	 *
	 * @return array<int, array<string, mixed>> The kinds to write.
	 *
	 * @spec openspec/specs/party-kind-registry/spec.md#requirement-pipelinq-shall-hold-the-vocabulary-of-party-kinds-req-pkr-001
	 */
	public function missingKinds(array $existingCodes): array {
		return array_values(
			array_filter(
				self::KINDS,
				static fn (array $kind): bool => in_array($kind['code'], $existingCodes, true) === false
			)
		);
	}//end missingKinds()

	/**
	 * Run the repair.
	 *
	 * @param IOutput $output Output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/party-kind-registry/spec.md#requirement-pipelinq-shall-hold-the-vocabulary-of-party-kinds-req-pkr-001
	 */
	#[Override]
	public function run(IOutput $output): void {
		$register = $this->resolvedRegisterId();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'partyKind_schema', '');
		if ($register === '' || $schema === '') {
			$output->info('Party kind registry not configured — skipping the seed.');
			return;
		}

		$missing = $this->missingKinds(existingCodes: array_keys($this->registry->vocabulary()));
		$target = new ObjectFindTarget(register: $register, schema: $schema);
		$seeded = $this->seedKinds(kinds: $missing, options: new ObjectSaveOptions(target: $target));

		$output->info(
			sprintf('Party kinds: %d seeded, %d already declared.', $seeded, (count(self::KINDS) - count($missing)))
		);

		$this->seedClientAcceptance(register: $register, output: $output);
	}//end run()

	/**
	 * Save each missing kind, logging the ones that fail.
	 *
	 * @param array<int,array<string,mixed>> $kinds   The kinds to seed.
	 * @param ObjectSaveOptions              $options Where the kinds are saved.
	 *
	 * @return int How many were saved.
	 */
	private function seedKinds(array $kinds, ObjectSaveOptions $options): int {
		$seeded = 0;
		foreach ($kinds as $kind) {
			if ($this->seedKind(kind: $kind, options: $options) === true) {
				$seeded++;
			}
		}

		return $seeded;
	}//end seedKinds()

	/**
	 * Save one kind; a failure is logged and reported as false.
	 *
	 * @param array<string,mixed> $kind    The kind to seed.
	 * @param ObjectSaveOptions   $options Where the kind is saved.
	 *
	 * @return bool True when the kind was saved.
	 */
	private function seedKind(array $kind, ObjectSaveOptions $options): bool {
		try {
			$this->objectService->saveObject(object: $kind, options: $options, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			$this->logger->error(
				'SeedPartyKinds: could not seed a party kind',
				['code' => $kind['code'], 'exception' => $e->getMessage()]
			);
			return false;
		}

		return true;
	}//end seedKind()

	/**
	 * Declare which kinds a client is offered, once: an acceptance an
	 * administrator has written or changed is never touched again.
	 *
	 * @param string  $register The register id.
	 * @param IOutput $output   Output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-a-client-records-what-kind-of-party-it-is
	 */
	private function seedClientAcceptance(string $register, IOutput $output): void {
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'partyKindAcceptance_schema', '');
		if ($schema === '' || $this->registry->acceptanceFor(recordType: self::CLIENT_KIND_RECORD_TYPE) !== null) {
			return;
		}

		try {
			$this->objectService->saveObject(
				object: ['recordType' => self::CLIENT_KIND_RECORD_TYPE, 'kinds' => self::CLIENT_KINDS],
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema)),
				_rbac: false,
				_multitenancy: false
			);
			$output->info('Party kinds: the kinds a client is offered are declared.');
		} catch (Throwable $e) {
			$this->logger->error(
				'SeedPartyKinds: could not declare the kinds a client is offered',
				['exception' => $e->getMessage()]
			);
		}
	}//end seedClientAcceptance()
}//end class
