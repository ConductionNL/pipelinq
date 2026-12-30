<?php

/**
 * Pipelinq demo-data setup.
 *
 * The first-time setup wizard's demo-data step: it lists the datasets the
 * operator can pick, records the choice, seeds the chosen dataset and answers
 * each action with the response the wizard shows.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Setup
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
 * @spec openspec/changes/first-time-setup/specs/first-time-setup/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Setup;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\DemoRegisterImporterInterface;
use OCA\Pipelinq\Kernel\Contracts\DemoSeedServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ExampleSetLoaderInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Lists, records and seeds the demo datasets of the setup wizard.
 *
 * @spec openspec/specs/first-time-setup/spec.md
 */
class DemoDataSetup {
	/**
	 * App-config key recording that the operator decided on demo data.
	 *
	 * An optional step the server can never report done covers the whole app
	 * with the setup wizard, so every choice, seeding included, writes it.
	 */
	private const DEMO_DATA_DECIDED_KEY = 'demo_data_decided';

	/**
	 * App-config key holding the dataset the operator picked.
	 */
	public const DATASET_KEY = 'demo_dataset';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig                        $appConfig        App-config reader/writer.
	 * @param DemoSeedServiceInterface          $demoSeedService  Demo-data seeding (same write path as occ).
	 * @param DemoRegisterImporterInterface     $registerImporter The example records descriptor, imported with the seed.
	 * @param LoggerInterface                   $logger           Logger.
	 * @param ExampleSetLoaderInterface|null    $exampleSets      The OpenRegister example sets this app ships (none when null).
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly DemoSeedServiceInterface $demoSeedService,
		private readonly DemoRegisterImporterInterface $registerImporter,
		private readonly LoggerInterface $logger,
		private readonly ?ExampleSetLoaderInterface $exampleSets=null,
	) {
	}//end __construct()

	/**
	 * Whether the operator already decided on demo data, by choosing, seeding or skipping.
	 *
	 * @return bool True once a decision or a dataset is stored.
	 *
	 * @spec openspec/changes/first-time-setup/specs/first-time-setup/spec.md
	 */
	public function isDecided(): bool {
		return $this->read(key: self::DEMO_DATA_DECIDED_KEY) !== ''
			|| $this->read(key: self::DATASET_KEY) !== '';
	}//end isDecided()

	/**
	 * Refuse a dataset name nothing ships, so an unknown value never reaches the seed step.
	 *
	 * @param mixed $dataset The posted dataset, or null when none was posted.
	 *
	 * @return DataResponse|null The refusal, or null when the dataset is known or absent.
	 *
	 * @spec openspec/changes/first-time-setup/specs/first-time-setup/spec.md
	 */
	public function refuseUnknownDataset(mixed $dataset): ?DataResponse {
		if ($dataset === null) {
			return null;
		}

		$named = 'that';
		if (is_scalar($dataset) === true) {
			$named = (string)$dataset;
		}

		$known = array_column($this->choices(), 'id');
		if (in_array($named, $known, true) === true) {
			return null;
		}

		return new DataResponse(['success' => false, 'message' => 'No dataset is called "' . $named . '".']);
	}//end refuseUnknownDataset()

	/**
	 * Skip demo data: choosing "None" is storing it, so both keys are written.
	 *
	 * @return DataResponse The wizard's answer.
	 *
	 * @spec openspec/changes/first-time-setup/specs/first-time-setup/spec.md
	 */
	public function skip(): DataResponse {
		$this->record(dataset: DemoSeedServiceInterface::NONE_DATASET, decision: 'skipped');

		return new DataResponse(
			['success' => true, 'message' => 'Demo data skipped. You can seed it later with `occ pipelinq:demo:seed`.']
		);
	}//end skip()

	/**
	 * Load the dataset the card's Load button names, or the one stored a step earlier.
	 *
	 * Nothing is stored before the seed succeeds, and there is no silent default:
	 * seeding because the operator clicked Run one step early would plant example
	 * objects nobody asked for.
	 *
	 * @param mixed $posted The dataset posted with the action, or null.
	 *
	 * @return DataResponse The wizard's answer.
	 *
	 * @spec openspec/changes/first-time-setup/specs/first-time-setup/spec.md
	 */
	public function load(mixed $posted): DataResponse {
		$refusal = $this->refuseUnknownDataset(dataset: $posted);
		if ($refusal !== null) {
			return $refusal;
		}

		$picked = (string)($posted ?? $this->read(key: self::DATASET_KEY));
		if ($picked === '') {
			return new DataResponse(['success' => false, 'message' => 'Pick a dataset first.']);
		}

		return $this->loadPicked(picked: $picked);
	}//end load()

	/**
	 * Seed the demo dataset this app builds.
	 *
	 * @return DataResponse The wizard's answer: the seed message, or why it failed.
	 *
	 * @spec openspec/changes/first-time-setup/specs/first-time-setup/spec.md
	 */
	public function seed(): DataResponse {
		try {
			$result = $this->demoSeedService->seed();
			if ($result['success'] === false) {
				return $this->failed(message: (string)($result['message'] ?? 'Demo seed failed.'), status: Http::STATUS_PRECONDITION_FAILED);
			}

			return new DataResponse(['success' => true, 'message' => $this->recordSeed(result: $result)]);
		} catch (\Throwable $e) {
			$this->logger->error('Pipelinq demo seed failed', ['exception' => $e->getMessage()]);
			return $this->failed(message: 'Demo seed failed: ' . $e->getMessage(), status: Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end seed()

	/**
	 * Load a picked dataset: none, an OpenRegister example set, or the app's own demo data.
	 *
	 * @param string $picked The picked dataset.
	 *
	 * @return DataResponse The wizard's answer.
	 */
	private function loadPicked(string $picked): DataResponse {
		if ($picked === DemoSeedServiceInterface::NONE_DATASET) {
			$this->record(dataset: DemoSeedServiceInterface::NONE_DATASET, decision: 'skipped');

			return new DataResponse(['success' => true, 'message' => 'No example data was seeded.']);
		}

		if ($this->exampleSets?->isKnown(set: $picked) === true) {
			return $this->loadExampleSet(set: $picked);
		}

		return $this->seed();
	}//end loadPicked()

	/**
	 * A failed seed's answer.
	 *
	 * @param string                                                         $message Why the seed failed.
	 * @param Http::STATUS_PRECONDITION_FAILED|Http::STATUS_INTERNAL_SERVER_ERROR $status  The HTTP status.
	 *
	 * @return DataResponse The answer.
	 */
	private function failed(string $message, int $status): DataResponse {
		return new DataResponse(['success' => false, 'message' => $message], $status);
	}//end failed()

	/**
	 * The datasets the operator can pick: the ones this app builds and the example sets.
	 *
	 * @return array<int,array<string,mixed>> The dataset choices.
	 *
	 * @spec openspec/changes/first-time-setup/specs/first-time-setup/spec.md
	 */
	public function choices(): array {
		$choices = $this->demoSeedService->listChoices();
		if ($this->exampleSets === null) {
			return $choices;
		}

		return array_merge($choices, $this->exampleSets->listChoices());
	}//end choices()

	/**
	 * Load one OpenRegister example set and record the pick.
	 *
	 * @param string $set The example set id.
	 *
	 * @return DataResponse The wizard's answer, with any new account passwords.
	 */
	private function loadExampleSet(string $set): DataResponse {
		$result = $this->exampleSets->load(set: $set);
		if ($result['success'] === false) {
			return new DataResponse(['success' => false, 'message' => $result['message']]);
		}

		$this->record(dataset: $set, decision: 'seeded');

		$message = $result['message'];
		if ($result['passwords'] !== []) {
			$lines = [];
			foreach ($result['passwords'] as $uid => $password) {
				$lines[] = $uid . ': ' . $password;
			}

			$message .= ' New accounts, shown only now: ' . implode(', ', $lines) . '.';
		}

		return new DataResponse(['success' => true, 'message' => $message, 'passwords' => $result['passwords']]);
	}//end loadExampleSet()

	/**
	 * Record a finished seed and describe it. Seeding is choosing the set, so the pick is written too.
	 *
	 * @param array $result The seed result with its created and skipped counts.
	 *
	 * @return string The message the wizard shows.
	 */
	private function recordSeed(array $result): string {
		$this->record(dataset: DemoSeedServiceInterface::DEMO_DATASET, decision: 'seeded');

		// The example records that used to ship inside the register descriptor.
		$example = $this->registerImporter->import();

		return sprintf(
			'Seeded %d demo object(s) (%d already present). Remove them any time with `occ pipelinq:demo:seed --remove`.',
			((int)array_sum($result['created']) + (int)$example['imported']),
			((int)array_sum($result['skipped']) + (int)$example['skipped']),
		);
	}//end recordSeed()

	/**
	 * Store the picked dataset and the decision about it.
	 *
	 * @param string $dataset  The dataset id.
	 * @param string $decision `seeded` or `skipped`.
	 *
	 * @return void
	 */
	private function record(string $dataset, string $decision): void {
		$this->appConfig->setValueString(AppIdentity::APP_ID, self::DATASET_KEY, $dataset);
		$this->appConfig->setValueString(AppIdentity::APP_ID, self::DEMO_DATA_DECIDED_KEY, $decision);
	}//end record()

	/**
	 * Read one app-config value, empty when unset.
	 *
	 * @param string $key The config key.
	 *
	 * @return string The stored value.
	 */
	private function read(string $key): string {
		return $this->appConfig->getValueString(AppIdentity::APP_ID, $key, '');
	}//end read()
}//end class
