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
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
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
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
		private readonly LeadStagePlacer $placer = new LeadStagePlacer(),
	) {
	}//end __construct()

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
		$register = $this->registerResolver->resolve();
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
