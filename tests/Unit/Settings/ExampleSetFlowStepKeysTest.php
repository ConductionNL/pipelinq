<?php
/**
 * Every flow step in pipelinq's example sets uses only the config keys its node
 * reads, so OpenRegister's flow publish gate (FlowNodePreflight) does not refuse
 * the flow at install. A later change to a node's contract shows up here.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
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
 * @link https://conduction.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-example-set-flows-publish-on-install
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The config keys of every example-set flow step.
 */
class ExampleSetFlowStepKeysTest extends TestCase {

	/**
	 * The keys each node type reads: OpenRegister lib/Service/Flow/Nodes/<Node>::configKeys(),
	 * pipelinq lib/Flow/<Node>::configKeys().
	 */
	private const KEYS = [
		'openregister.trigger-object'   => ['event', 'register', 'schema', 'scope', 'transition', 'changedFields'],
		'openregister.trigger-schedule' => ['cron', 'runAs', 'timezone'],
		'openregister.switch'           => [],
		'openregister.end'              => ['error', 'message', 'next'],
		'openregister.wait'             => ['for', 'until'],
		'openregister.send-email'       => ['recipients', 'subject', 'body', 'externalRecipients', 'messageCategory'],
		'openregister.send-notification' => ['recipients', 'title', 'message'],
		'openregister.object-read'      => ['register', 'schema', 'filters', 'fanOut', 'limit', 'output'],
		'openregister.object-write'     => [
			'register', 'schema', 'operation', 'fields', 'payloadFrom', 'match', 'replace', 'bulk', 'skipWhen', 'output',
			'confirmDelete', 'permanent', 'maxWrites', 'onConflict', 'onMissing', 'onNoMatch', 'subjectRole',
		],
		'openregister.link-object'      => ['register', 'schema', 'data', 'relation', 'handoff'],
		'openregister.route'            => ['rules', 'default'],
		'openregister.set-fields'       => ['set', 'compute', 'rename', 'remove', 'keepOnlySet'],
		'pipelinq.journey-action'       => ['journey'],
		'pipelinq.convert-to-woo-request' => [],
	];

	/**
	 * Every step of every flow: a known node type, only keys it reads, and no bare run-time template.
	 *
	 * @return void
	 */
	public function testEveryFlowStepUsesOnlyTheKeysItsNodeReads(): void {
		$steps = 0;
		foreach ($this->flows() as $label => $flow) {
			foreach (($flow['nodes'] ?? []) as $node) {
				$steps++;
				$where = $label.' step '.($node['id'] ?? '?');
				$this->assertArrayHasKey(key: $node['type'], array: self::KEYS, message: $where.': node type has no key list here');
				$config = ($node['config'] ?? []);
				$this->assertIsArray(actual: $config, message: $where.': config is an object');
				$this->assertSame(
					expected: [],
					actual: array_values(array_diff(array_keys($config), self::KEYS[$node['type']])),
					message: $where.': keys its node never reads'
				);
				// The set fills every {{...}} itself; a template the flow fills when it runs is written {{runtime:...}}.
				$this->assertDoesNotMatchRegularExpression(
					pattern: '/\{\{\s/',
					string: (string) json_encode($config),
					message: $where.': write run-time templates as {{runtime:...}}'
				);
			}
		}

		$this->assertGreaterThan(expected: 40, actual: $steps, message: 'the Zuiddrecht flows are read');
	}//end testEveryFlowStepUsesOnlyTheKeysItsNodeReads()

	/**
	 * A schedule needs the user its runs act as; a reminder or mail names its recipients and its text.
	 *
	 * @return void
	 */
	public function testStepsCarryWhatTheirNodeRequires(): void {
		foreach ($this->flows() as $label => $flow) {
			foreach (($flow['nodes'] ?? []) as $node) {
				$config = ($node['config'] ?? []);
				$where  = $label.' step '.$node['id'];
				match ($node['type']) {
					'openregister.trigger-schedule' => $this->assertNotEmpty(actual: ($config['runAs'] ?? ''), message: $where.': runAs'),
					'openregister.send-notification' => $this->assertNotEmpty(actual: ($config['message'] ?? ''), message: $where.': message'),
					'openregister.send-email' => $this->assertNotEmpty(actual: ($config['body'] ?? ''), message: $where.': body'),
					'openregister.wait' => $this->assertNotFalse(
						condition: strtotime('+'.($config['for'] ?? '')),
						message: $where.': a duration strtotime reads'
					),
					default => null,
				};
				if (in_array($node['type'], ['openregister.send-notification', 'openregister.send-email'], true) === true) {
					$this->assertNotEmpty(actual: ($config['recipients'] ?? []), message: $where.': recipients');
				}
			}
		}
	}//end testStepsCarryWhatTheirNodeRequires()

	/**
	 * Every flow declared in every example-set fragment, keyed by file and flow key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function flows(): array {
		$root  = __DIR__.'/../../../lib/Settings/example-sets';
		$files = array_merge(glob($root.'/*.json'), glob($root.'/*/*.json'));
		$flows = [];
		foreach ($files as $file) {
			$part = json_decode((string) file_get_contents($file), true);
			foreach ((array) ($part['flows'] ?? []) as $entry) {
				$flows[basename($file).' '.$entry['key']] = (array) ($entry['data'] ?? []);
			}
		}

		$this->assertNotSame(expected: [], actual: $flows, message: 'example-set flows are found');

		return $flows;
	}//end flows()
}//end class
