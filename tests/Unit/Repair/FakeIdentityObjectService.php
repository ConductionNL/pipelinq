<?php

/**
 * A recording stand-in for the OpenRegister object service, for the identity repair tests.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Repair
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Repair;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use RuntimeException;

/**
 * Serves rows per schema and records every read and save. A schema whose rows
 * are a string throws that string on read; a schema named in $failSaves throws
 * on save.
 */
final class FakeIdentityObjectService {
	/**
	 * Rows per schema, or an error message to throw.
	 *
	 * @var array<string, array<int, mixed>|string>
	 */
	public array $rows = [];

	/**
	 * Schemas whose saves throw.
	 *
	 * @var array<int, string>
	 */
	public array $failSaves = [];

	/**
	 * Every read as [register, schema, config].
	 *
	 * @var array<int, array{0: string, 1: string, 2: array<string, mixed>}>
	 */
	public array $reads = [];

	/**
	 * Every save as [register, schema, uuid, object].
	 *
	 * @var array<int, array{0: string, 1: string, 2: ?string, 3: array<string, mixed>}>
	 */
	public array $saved = [];

	/**
	 * How many operations ran as the system user.
	 *
	 * @var integer
	 */
	public int $systemRuns = 0;

	/**
	 * The register last set.
	 *
	 * @var string
	 */
	private string $register = '';

	/**
	 * The schema last set.
	 *
	 * @var string
	 */
	private string $schema = '';

	/**
	 * Set the register.
	 *
	 * @param string $register The register.
	 *
	 * @return static
	 */
	public function setRegister(string $register): static {
		$this->register = $register;
		return $this;
	}//end setRegister()

	/**
	 * Set the schema.
	 *
	 * @param string $schema The schema.
	 *
	 * @return static
	 */
	public function setSchema(string $schema): static {
		$this->schema = $schema;
		return $this;
	}//end setSchema()

	/**
	 * Read the rows of the schema set.
	 *
	 * @param array<string, mixed> $config The read config.
	 *
	 * @return array<int, mixed> The rows.
	 *
	 * @throws RuntimeException When the schema's rows are an error message.
	 */
	public function findAll(array $config=[]): array {
		$this->reads[] = [$this->register, $this->schema, $config];
		$rows = ($this->rows[$this->schema] ?? []);
		if (is_string($rows) === true) {
			throw new RuntimeException($rows);
		}

		return $rows;
	}//end findAll()

	/**
	 * Record a save; the target of the options is what is recorded.
	 *
	 * @param array<string, mixed> $object  The object.
	 * @param ObjectSaveOptions    $options The options.
	 *
	 * @return array<string, mixed> The object.
	 *
	 * @throws RuntimeException When the target schema is in $failSaves.
	 */
	public function saveObject(array $object, ObjectSaveOptions $options=new ObjectSaveOptions()): array {
		if (in_array($options->target->schema, $this->failSaves, true) === true) {
			throw new RuntimeException('save refused');
		}

		$this->saved[] = [$options->target->register, $options->target->schema, $options->uuid, $object];
		return $object;
	}//end saveObject()

	/**
	 * Run an operation as the system user.
	 *
	 * @param callable $operation The operation.
	 *
	 * @return mixed What the operation returns.
	 */
	public function runAsSystem(callable $operation): mixed {
		$this->systemRuns++;
		return $operation();
	}//end runAsSystem()
}//end class
