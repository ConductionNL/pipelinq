<?php

/**
 * Pipelinq full export: the objects of one schema.
 *
 * Reads every object of a configured pipelinq schema, page by page, past the
 * per-user read rules (REQ-DPE-002), for the full-export archive. A page that
 * fails fails the read: an archive with a schema silently cut short reads as
 * complete and is not.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Export
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/data-portability-full-export/specs/data-portability/spec.md#REQ-DPE-002
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Export;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Util\CastingPayloadToArray;
use OCP\IAppConfig;
use RuntimeException;
use Throwable;

/**
 * Reads every object of a schema for the full export.
 *
 * @spec openspec/changes/data-portability-full-export/specs/data-portability/spec.md#REQ-DPE-002
 */
class FullExportRows {
	use CastingPayloadToArray {
		toArray as private;
	}

	/**
	 * Objects read per page.
	 *
	 * @var int
	 */
	private const PAGE_SIZE = 500;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param IAppConfig             $appConfig     The configured schema ids.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 *
	 * @spec openspec/changes/data-portability-full-export/specs/data-portability/spec.md#REQ-DPE-002
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Every object of a schema, read past per-user rules, or null when this
	 * instance never configured the schema (so it holds no objects).
	 *
	 * @param string $slug The schema slug.
	 *
	 * @return list<array<string, mixed>>|null The objects.
	 *
	 * @throws RuntimeException When a page cannot be read.
	 *
	 * @spec openspec/changes/data-portability-full-export/specs/data-portability/spec.md#REQ-DPE-002
	 */
	public function rowsOf(string $slug): ?array {
		$register = $this->registerResolver->resolve();
		$schema   = $this->appConfig->getValueString(AppIdentity::APP_ID, $slug . '_schema', '');
		if ($register === '' || $schema === '') {
			return null;
		}

		return $this->allRows(slug: $slug, filters: ['register' => $register, 'schema' => $schema]);
	}//end rowsOf()

	/**
	 * Every object of a configured schema, page by page, read past per-user rules.
	 *
	 * @param string                $slug    The schema slug, for the error.
	 * @param array<string, string> $filters The register and schema ids.
	 *
	 * @return list<array<string, mixed>> The objects.
	 *
	 * @throws RuntimeException When a page cannot be read.
	 */
	private function allRows(string $slug, array $filters): array {
		$rows   = [];
		$offset = 0;
		do {
			$page = $this->pageOf(slug: $slug, config: ['filters' => $filters, 'limit' => self::PAGE_SIZE, 'offset' => $offset]);
			foreach ($page as $object) {
				$rows[] = $this->toArray(object: $object);
			}

			$pageSize = count($page);
			$offset  += self::PAGE_SIZE;
		} while ($pageSize === self::PAGE_SIZE);

		return $rows;
	}//end allRows()

	/**
	 * One page of a schema's objects.
	 *
	 * @param string               $slug   The schema slug, for the error.
	 * @param array<string, mixed> $config The findAll config: filters, limit and offset.
	 *
	 * @return array<mixed> The objects on the page.
	 *
	 * @throws RuntimeException When the page cannot be read.
	 */
	private function pageOf(string $slug, array $config): array {
		try {
			return $this->objectService->findAll(
				config: $config,
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			throw new RuntimeException('The objects of schema ' . $slug . ' could not be read: ' . $e->getMessage(), 0, $e);
		}
	}//end pageOf()
}//end class
