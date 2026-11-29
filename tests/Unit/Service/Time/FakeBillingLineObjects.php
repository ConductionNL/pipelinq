<?php

/**
 * In-memory OpenRegister object service for the billing-line booking tests.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Time
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Time;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * In-memory OR ObjectService: billing lines by uuid, recording saves.
 *
 * @SuppressWarnings(PHPMD.UnusedFormalParameter) Mirrors the real ObjectService signature.
 */
class FakeBillingLineObjects {

	/**
	 * Lines by uuid.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public array $lines = [];

	/**
	 * The saves made: uuid, data, register, schema, rbac.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $saves = [];

	/**
	 * The filters of the reads made.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $reads = [];

	/**
	 * One page of lines.
	 *
	 * @param array<string, mixed> $config        The findAll config.
	 * @param bool                 $_rbac         Whether RBAC applies.
	 * @param bool                 $_multitenancy Whether multitenancy applies.
	 *
	 * @return array<int, array<string, mixed>> The page.
	 */
	public function findAll(array $config, bool $_rbac = true, bool $_multitenancy = true): array {
		$this->reads[] = $config['filters'] + ['rbac' => $_rbac];
		$rows = [];
		foreach ($this->lines as $uuid => $data) {
			$rows[] = $data + ['@self' => ['id' => $uuid]];
		}

		return array_slice($rows, (int)($config['offset'] ?? 0), (int)($config['limit'] ?? 100));
	}//end findAll()

	/**
	 * Save a line.
	 *
	 * @param array<string, mixed> $object        The data.
	 * @param ObjectSaveOptions    $options       Target and uuid.
	 * @param bool                 $_rbac         Whether RBAC applies.
	 * @param bool                 $_multitenancy Whether multitenancy applies.
	 *
	 * @return array<string, mixed> The saved data.
	 */
	public function saveObject(array $object, ObjectSaveOptions $options, bool $_rbac = true, bool $_multitenancy = true): array {
		$this->saves[] = [
			'uuid' => $options->uuid,
			'data' => $object,
			'register' => $options->target->register,
			'schema' => $options->target->schema,
			'rbac' => $_rbac,
		];
		$this->lines[(string)$options->uuid] = $object;
		return $object;
	}//end saveObject()
}//end class
