<?php

/**
 * Pipelinq LeadPipelineDefault.
 *
 * The pipeline a new lead lands in when nothing names one: the lead pipeline
 * marked default, else the first lead pipeline (LeadStagePlacer decides). A
 * lead's `pipeline` is required by its schema, and OpenRegister checks that
 * before LeadStageCreatingListener can fill it in, so a writer that cannot
 * choose a pipeline itself (a landing-page form) carries this one.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Util\ResolvesRegister;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Finds the id of the default lead pipeline.
 *
 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
 */
class LeadPipelineDefault {
	use ResolvesRegister;

	/**
	 * At most this many pipelines are read, as LeadStageCreatingListener does.
	 *
	 * @var int
	 */
	private const PIPELINE_LIMIT = 200;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig         $appConfig The app config holding the register and pipeline schema ids.
	 * @param ContainerInterface $container Resolves OpenRegister's ObjectService.
	 * @param LoggerInterface    $logger    Logs a pipeline read that failed.
	 * @param LeadStagePlacer    $placer    Picks the default lead pipeline.
	 * @param LeadOpeningPipelineChooser $chooser Chooses where a list opens from the open-lead counts.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly LeadStagePlacer $placer = new LeadStagePlacer(),
		private readonly LeadOpeningPipelineChooser $chooser = new LeadOpeningPipelineChooser(),
	) {
	}//end __construct()

	/**
	 * The id of the lead pipeline a list opens on: where the open leads are
	 * (REQ-RAF-021). With fewer than two lead pipelines no leads are counted.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/pipeline/spec.md#requirement-the-board-opens-where-the-open-leads-are-req-raf-021
	 */
	public function openingPipelineId(): string {
		$leadPipelines = array_values(
			array_filter(
				$this->pipelines(),
				fn (array $pipeline): bool => $this->placer->appliesToLeads(pipeline: $pipeline)
			)
		);
		$openCounts    = $this->openCountsOf(pipelines: $leadPipelines);

		return $this->chooser->choose(pipelines: $leadPipelines, openCounts: $openCounts);
	}//end openingPipelineId()

	/**
	 * The open-lead count of each pipeline that has an id, by id; none are
	 * counted with fewer than two lead pipelines.
	 *
	 * @param array<int, array<string, mixed>> $pipelines The lead pipelines.
	 *
	 * @return array<string, int>
	 */
	private function openCountsOf(array $pipelines): array {
		$openCounts = [];
		if (count($pipelines) < 2) {
			return $openCounts;
		}

		foreach ($pipelines as $pipeline) {
			$id = trim((string)($pipeline['id'] ?? ''));
			if ($id !== '') {
				$openCounts[$id] = $this->openLeadCount(pipelineId: $id);
			}
		}

		return $openCounts;
	}//end openCountsOf()

	/**
	 * How many open leads a pipeline holds; 0 when they cannot be counted.
	 * Only leads whose stored status is `open` are counted: a lead imported
	 * without a status is not, unlike the board's own count in the frontend.
	 *
	 * @param string $pipelineId The pipeline id.
	 *
	 * @return int
	 */
	private function openLeadCount(string $pipelineId): int {
		$register = $this->resolvedRegisterId();
		$schema   = $this->appConfig->getValueString(AppIdentity::APP_ID, 'lead_schema', '');
		if ($register === '' || $schema === '') {
			return 0;
		}

		try {
			return (int)$this->container->get('OCA\OpenRegister\Service\ObjectService')->count(
				config: ['filters' => ['register' => $register, 'schema' => $schema, 'status' => 'open', 'pipeline' => $pipelineId]],
			);
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq: could not count the open leads of a pipeline', ['exception' => $e->getMessage()]);
			return 0;
		}
	}//end openLeadCount()

	/**
	 * The id of the default lead pipeline, or an empty string when there is none.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
	 */
	public function pipelineId(): string {
		$pipeline = $this->placer->defaultPipeline(pipelines: $this->pipelines());

		return trim((string)($pipeline['id'] ?? ''));
	}//end pipelineId()

	/**
	 * The stored pipelines as arrays.
	 *
	 * Pipelines are configuration, not personal data, so they are read without
	 * the caller's access checks, the same as LeadStageCreatingListener reads them.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function pipelines(): array {
		$register = $this->resolvedRegisterId();
		$schema   = $this->appConfig->getValueString(AppIdentity::APP_ID, 'pipeline_schema', '');
		if ($register === '' || $schema === '') {
			return [];
		}

		try {
			$rows = $this->container->get('OCA\OpenRegister\Service\ObjectService')->findAll(
				config: ['filters' => ['register' => $register, 'schema' => $schema], 'limit' => self::PIPELINE_LIMIT],
				_rbac: false,
				_multitenancy: false,
			);
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq: could not read pipelines to find the default lead pipeline', ['exception' => $e->getMessage()]);
			return [];
		}

		return $this->arrayRows(rows: ($rows ?? []));
	}//end pipelines()

	/**
	 * The rows as arrays: entities serialised, anything without an array shape dropped.
	 *
	 * @param iterable<mixed> $rows The findAll rows.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function arrayRows(iterable $rows): array {
		$arrays = [];
		foreach ($rows as $row) {
			if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
				$row = $row->jsonSerialize();
			}

			if (is_array($row) === true) {
				$arrays[] = $row;
			}
		}

		return $arrays;
	}//end arrayRows()
}//end class
