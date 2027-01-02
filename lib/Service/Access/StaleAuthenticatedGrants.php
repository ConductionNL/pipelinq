<?php

/**
 * Pipelinq stale `authenticated` grants
 *
 * An import writes the shipped authorization blocks over the installed
 * schemas, but never takes out a rule the shipped block no longer has. An
 * installation that imported an older register therefore keeps every plain
 * `authenticated` grant an older version wrote. This class takes such a
 * grant out of read, update, delete and export wherever the shipped block
 * for that verb does not grant plain `authenticated` itself.
 *
 * Only the plain string `authenticated` is taken out. A conditional rule
 * (`{"group": "authenticated", "match": ...}`), `public`, the staff group,
 * the service accounts and the groups RegisterAccessSync writes stay as they
 * are. A verb that would be left with no rule gets the shipped rules for
 * that verb, or the register's when the schema ships none. A schema in one
 * of pipelinq's registers that the register no longer ships is held to the
 * register's rules the same way.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Access
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/register-access/spec.md#requirement-pipelinqs-registers-are-closed-to-everybody-outside-the-staff
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Access;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Take plain `authenticated` grants the shipped register no longer has out of the installed schemas.
 *
 * @spec openspec/specs/register-access/spec.md#requirement-pipelinqs-registers-are-closed-to-everybody-outside-the-staff
 */
class StaleAuthenticatedGrants {

	/**
	 * The plain rule that admits every signed-in account.
	 */
	public const AUTHENTICATED = 'authenticated';

	/**
	 * The verbs a stale plain `authenticated` is taken out of.
	 */
	public const VERBS = ['read', 'update', 'delete', 'export'];

	/**
	 * Constructor.
	 *
	 * @param ConfigFileLoaderService $loader    The shipped register, fragments merged.
	 * @param ContainerInterface      $container Resolves OpenRegister's mappers.
	 * @param LoggerInterface         $logger    Records what was taken out.
	 */
	public function __construct(
		private readonly ConfigFileLoaderService $loader,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Take the stale grants out of every installed schema of pipelinq's registers.
	 *
	 * @return int The number of schemas written, or -1 when OpenRegister or the shipped register is unavailable.
	 *
	 * @spec openspec/specs/register-access/spec.md#requirement-pipelinqs-registers-are-closed-to-everybody-outside-the-staff
	 */
	public function drop(): int {
		try {
			$components = ($this->loader->loadConfigurationFile()['components'] ?? []);
			$registers  = $this->container->get(RegisterAccessSync::REGISTER_MAPPER);
			$schemas    = $this->container->get(RegisterAccessSync::SCHEMA_MAPPER);
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq: stale access rules could not be checked', ['error' => $e->getMessage()]);
			return -1;
		}

		$written = 0;
		foreach (RegisterAccessSync::REGISTERS as $slug) {
			$register = $this->findRegister(registers: $registers, slug: $slug);
			if ($register === null) {
				continue;
			}

			$fallback = (array)($components['registers'][$slug]['authorization'] ?? []);
			foreach ((array)$register->getSchemas() as $schemaId) {
				$written += $this->repairSchema(
					schemas: $schemas,
					target: ['schemaId' => $schemaId, 'shipped' => (array)($components['schemas'] ?? []), 'fallback' => $fallback]
				);
			}
		}

		return $written;
	}//end drop()

	/**
	 * Repair one installed schema against its shipped block.
	 *
	 * @param object               $schemas The schema mapper.
	 * @param array<string, mixed> $target  The `schemaId`, the `shipped` schemas by slug (a schema missing there
	 *                                      ships no block) and the `fallback`, the shipped block of the schema's register.
	 *
	 * @return int 1 when written, else 0.
	 */
	private function repairSchema(object $schemas, array $target): int {
		$shipped  = (array)$target['shipped'];
		$fallback = (array)$target['fallback'];
		$schema   = $this->findSchema(schemas: $schemas, schemaId: $target['schemaId']);
		if ($schema === null) {
			return 0;
		}

		$current = $schema->getAuthorization();
		if (is_array($current) === false || $current === []) {
			return 0;
		}

		$own  = (array)($shipped[(string)$schema->getSlug()]['authorization'] ?? []);
		$next = self::repaired(installed: $current, shipped: $own, fallback: $fallback);
		return $this->writeRepaired(schemas: $schemas, change: ['schema' => $schema, 'before' => $current, 'after' => $next]);
	}//end repairSchema()

	/**
	 * Write a repaired block to its schema, when the repair changed anything.
	 *
	 * @param object                                                             $schemas The schema mapper.
	 * @param array{schema: object, before: array<string, mixed>, after: array<string, mixed>} $change  The schema, its installed and its repaired block.
	 *
	 * @return int 1 when written, else 0.
	 */
	private function writeRepaired(object $schemas, array $change): int {
		['schema' => $schema, 'before' => $before, 'after' => $after] = $change;
		if ($after === $before) {
			return 0;
		}

		$slug = (string)$schema->getSlug();
		if ($this->saveBlock(schemas: $schemas, change: $change) === false) {
			return 0;
		}

		$this->logger->info(
			'Pipelinq: took the plain authenticated grant out of schema '.$slug,
			['schema' => $slug, 'verbs' => self::changedVerbs(before: $before, after: $after)]
		);
		return 1;
	}//end writeRepaired()

	/**
	 * Save the repaired block on its schema; a failed save is logged.
	 *
	 * @param object                                         $schemas The schema mapper.
	 * @param array{schema: object, after: array<string, mixed>} $change  The schema and its repaired block.
	 *
	 * @return bool True when saved.
	 */
	private function saveBlock(object $schemas, array $change): bool {
		$schema = $change['schema'];
		try {
			$schema->setAuthorization($change['after']);
			$schemas->update($schema);
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq: stale access rules could not be written', ['schema' => (string)$schema->getSlug(), 'error' => $e->getMessage()]);
			return false;
		}

		return true;
	}//end saveBlock()

	/**
	 * The installed block with every stale plain `authenticated` taken out.
	 *
	 * @param array<string, mixed> $installed The installed block.
	 * @param array<string, mixed> $shipped   The shipped block of the same schema (empty when it ships none).
	 * @param array<string, mixed> $fallback  The shipped block of the schema's register.
	 *
	 * @return array<string, mixed> The repaired block.
	 *
	 * @spec openspec/specs/register-access/spec.md#requirement-pipelinqs-registers-are-closed-to-everybody-outside-the-staff
	 */
	public static function repaired(array $installed, array $shipped, array $fallback): array {
		foreach (self::VERBS as $verb) {
			$rules = ($installed[$verb] ?? null);
			if (is_array($rules) === false
				|| in_array(self::AUTHENTICATED, $rules, true) === false
				|| self::grantsAuthenticated(rules: ($shipped[$verb] ?? null)) === true
			) {
				continue;
			}

			$kept = array_values(array_filter($rules, static fn ($rule): bool => $rule !== self::AUTHENTICATED));
			if ($kept === []) {
				$kept = self::replacement(shipped: ($shipped[$verb] ?? null), fallback: ($fallback[$verb] ?? null));
			}

			$installed[$verb] = $kept;
		}

		return $installed;
	}//end repaired()

	/**
	 * Whether a rule list grants the plain `authenticated` rule.
	 *
	 * @param mixed $rules The rule list, or null.
	 *
	 * @return bool
	 */
	private static function grantsAuthenticated(mixed $rules): bool {
		return is_array($rules) === true && in_array(self::AUTHENTICATED, $rules, true) === true;
	}//end grantsAuthenticated()

	/**
	 * The rules for a verb that would be left empty: the shipped ones, else the register's.
	 *
	 * @param mixed $shipped  The schema's shipped rules for the verb, or null.
	 * @param mixed $fallback The register's shipped rules for the verb, or null.
	 *
	 * @return array<int, mixed>
	 */
	private static function replacement(mixed $shipped, mixed $fallback): array {
		if (is_array($shipped) === true && $shipped !== []) {
			return array_values($shipped);
		}

		if (is_array($fallback) === true && $fallback !== []) {
			return array_values($fallback);
		}

		return [RegisterAccessSync::STAFF_GROUP];
	}//end replacement()

	/**
	 * The verbs whose rules differ between two blocks.
	 *
	 * @param array<string, mixed> $before The block before.
	 * @param array<string, mixed> $after  The block after.
	 *
	 * @return array<int, string>
	 */
	private static function changedVerbs(array $before, array $after): array {
		return array_values(array_filter(self::VERBS, static fn (string $verb): bool => ($before[$verb] ?? null) !== ($after[$verb] ?? null)));
	}//end changedVerbs()

	/**
	 * Find a register by slug.
	 *
	 * @param object $registers The register mapper.
	 * @param string $slug      The register slug.
	 *
	 * @return object|null
	 */
	private function findRegister(object $registers, string $slug): ?object {
		try {
			return $registers->find($slug, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			return null;
		}
	}//end findRegister()

	/**
	 * A schema by id, or null when it cannot be read.
	 *
	 * @param object $schemas  The schema mapper.
	 * @param mixed  $schemaId The schema id.
	 *
	 * @return object|null
	 */
	private function findSchema(object $schemas, mixed $schemaId): ?object {
		try {
			return $schemas->find($schemaId, [], _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			return null;
		}
	}//end findSchema()
}//end class
