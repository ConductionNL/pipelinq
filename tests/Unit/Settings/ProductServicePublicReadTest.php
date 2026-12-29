<?php

/**
 * Anyone may read a published, current service; nothing else of product is public.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-11-28-product-service-catalogue-public/tasks.md#2-publication
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Task 2.2 against the register as the import composes it.
 *
 * The public read rules on product are evaluated here the way OpenRegister's
 * conditional RBAC reads them: every key of a rule's match must hold, a plain
 * value is equality, `$now` is the current time as `Y-m-d H:i:s`, and a missing
 * field fails every comparison except `$exists: false`.
 */
#[CoversClass(\OCA\Pipelinq\Service\ConfigFileLoaderService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ConfigFragmentValue::class)]
class ProductServicePublicReadTest extends TestCase {

	/**
	 * The moment the cases below are judged at.
	 *
	 * @var string
	 */
	private const NOW = '2026-11-28 12:00:00';

	/**
	 * The product schema's authorization as the import composes it.
	 *
	 * @return array<string, list<mixed>> The authorization block.
	 */
	private function authorization(): array {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));

		$register = (new ConfigFileLoaderService(appManager: $appManager))->loadConfigurationFile();
		$auth     = ($register['components']['schemas']['product']['authorization'] ?? null);
		$this->assertIsArray(actual: $auth, message: 'The product schema carries no authorization.');

		return $auth;
	}//end authorization()

	/**
	 * Whether one match term holds for a value.
	 *
	 * @param mixed $value   The object's value, null when the field is absent.
	 * @param bool  $present Whether the field is set.
	 * @param mixed $term    The term: a plain value or an operator map.
	 *
	 * @return bool
	 */
	private function holds(mixed $value, bool $present, mixed $term): bool {
		if (is_array($term) === false) {
			return $present === true && $value === $term;
		}

		foreach ($term as $operator => $operand) {
			if ($operand === '$now') {
				$operand = self::NOW;
			}

			$ok      = match ($operator) {
				'$exists' => ($present === $operand),
				'$lte'    => ($present === true && (string)$value <= $operand),
				'$gt'     => ($present === true && (string)$value > $operand),
				default   => $this->fail(message: 'Operator not expected in a public product rule: '.$operator),
			};
			if ($ok === false) {
				return false;
			}
		}

		return true;
	}//end holds()

	/**
	 * Whether an anonymous visitor may read the object.
	 *
	 * @param array<string, mixed> $object The product.
	 *
	 * @return bool
	 */
	private function publicMayRead(array $object): bool {
		foreach ($this->authorization()['read'] as $rule) {
			if ($rule === 'public') {
				return true;
			}

			if (is_array($rule) === false || ($rule['group'] ?? null) !== 'public') {
				continue;
			}

			$all = true;
			foreach ($rule['match'] as $field => $term) {
				if ($this->holds(value: ($object[$field] ?? null), present: array_key_exists($field, $object), term: $term) === false) {
					$all = false;
					break;
				}
			}

			if ($all === true) {
				return true;
			}
		}//end foreach

		return false;
	}//end publicMayRead()

	/**
	 * The anonymous cases of task 2.2: published current service yes, the rest no.
	 *
	 * @return array<string, array{array<string, mixed>, bool}>
	 */
	public static function cases(): array {
		$service = ['type' => 'service', 'status' => 'active', 'publishFrom' => '2026-11-01'];

		return [
			'published, no end'        => [$service, true],
			'published, ends later'    => [$service + ['publishUntil' => '2026-12-31'], true],
			'published from today'     => [['publishFrom' => '2026-11-28'] + $service, true],
			'ended today'              => [$service + ['publishUntil' => '2026-11-28'], false],
			'ended before'             => [$service + ['publishUntil' => '2026-11-15'], false],
			'scheduled'                => [['publishFrom' => '2026-12-01'] + $service, false],
			'concept (draft)'          => [['status' => 'draft'] + $service, false],
			'discontinued'             => [['status' => 'discontinued'] + $service, false],
			'no publication date'      => [['type' => 'service', 'status' => 'active'], false],
			'goods'                    => [['type' => 'product'] + $service, false],
		];
	}//end cases()

	/**
	 * Each case is or is not readable without signing in.
	 *
	 * @param array<string, mixed> $object   The product.
	 * @param bool                 $expected Whether the public may read it.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testOnlyAPublishedCurrentServiceIsPublic(array $object, bool $expected): void {
		$this->assertSame(expected: $expected, actual: $this->publicMayRead(object: $object));
	}//end testOnlyAPublishedCurrentServiceIsPublic()

	/**
	 * Public appears only as the two conditional reads; staff keep their grants.
	 *
	 * @return void
	 */
	public function testPublicIsOnlyAConditionalRead(): void {
		$auth = $this->authorization();

		foreach ($auth as $verb => $rules) {
			$this->assertNotContains(needle: 'public', haystack: $rules, message: $verb.' is not open to everyone.');
			if ($verb === 'read') {
				continue;
			}

			foreach ($rules as $rule) {
				$this->assertIsString(actual: $rule, message: $verb.' has no conditional rule.');
			}
		}

		$conditional = array_values(array_filter($auth['read'], 'is_array'));
		$this->assertCount(expectedCount: 2, haystack: $conditional);
		foreach ($conditional as $rule) {
			$this->assertSame(expected: 'public', actual: $rule['group']);
			$this->assertSame(expected: ['type', 'status', 'publishFrom', 'publishUntil'], actual: array_keys($rule['match']));
			// A published service is world-readable, so it reads across organisations (openregister rbac-cross-organisation-is-explicit).
			$this->assertTrue(condition: $rule['crossOrganisation'] ?? false);
		}

		$this->assertSame(expected: ['sales', 'user:pipelinq-system', 'authenticated'], actual: array_values(array_filter($auth['read'], 'is_string')));
		$this->assertSame(expected: ['sales', 'user:pipelinq-system'], actual: $auth['update']);
	}//end testPublicIsOnlyAConditionalRead()
}//end class
