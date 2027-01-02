<?php

/**
 * Tests for the shipped "Answer a demo access request" flow.
 *
 * The flow is configuration, so a wrong key fails nowhere loudly: a step with
 * a key its node does not read is refused when the flow is published, a flow
 * shipped enabled mails people on an instance whose administrator never
 * asked for it, and a password typed into the definition is public the
 * moment the repository is. Each of those is asserted here.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-a-demo-access-request-gets-an-automatic-answer
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Flow\MailAccountSendNode;
use OCA\Pipelinq\Flow\SecretSettingNode;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class DemoAccessAnswerFlowTest extends TestCase {

	/**
	 * The keys each node type reads: OpenRegister lib/Service/Flow/Nodes/<Node>::configKeys(),
	 * pipelinq lib/Flow/<Node>::configKeys().
	 */
	private const KEYS = [
		'openregister.trigger-schedule' => ['cron', 'runAs', 'timezone'],
		'openregister.object-read'      => ['register', 'schema', 'filters', 'fanOut', 'limit', 'paged', 'output'],
		'openregister.set-fields'       => ['set', 'compute', 'rename', 'remove', 'keepOnlySet', 'count'],
		'openregister.object-write'     => [
			'register', 'schema', 'operation', 'fields', 'payloadFrom', 'match', 'replace', 'bulk', 'skipWhen', 'output',
			'confirmDelete', 'permanent', 'maxWrites', 'onConflict', 'onMissing', 'onNoMatch', 'subjectRole',
		],
		'openregister.object-note'      => [
			'uuid', 'message', 'visibility', 'externalId', 'dedupe', 'author', 'authorName', 'unknownAuthor', 'sourceSystem',
			'sourceUrl', 'sourceVersion', 'metadata', 'createdAt', 'failFast', 'sourceVisibility', 'visibilityMap', 'adopt',
			'adoptAuthor', 'adoptText', 'sync', 'deleted',
		],
		'openregister.end'              => ['error', 'message', 'next'],
		SecretSettingNode::NODE_ID      => ['setting', 'field'],
		MailAccountSendNode::NODE_ID    => ['to', 'subject', 'body'],
	];

	/**
	 * The demo accounts the mail names, as the Zuiddrecht login page named them.
	 */
	private const ACCOUNTS = ['pieter', 'marieke', 'sanne', 'hanneke', 'communicatie', 'beheer', 'nieuw'];

	/**
	 * The raw fragment file.
	 *
	 * @var string
	 */
	private string $raw;

	/**
	 * The parsed register fragment.
	 *
	 * @var array<string, mixed>
	 */
	private array $fragment;

	/**
	 * Parse the fragment once per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$path = (__DIR__ . '/../../../lib/Settings/register.d/95-lead-demo-access-answer.json');
		$this->assertFileExists(filename: $path);
		$this->raw = (string) file_get_contents($path);
		$this->fragment = (array) json_decode($this->raw, true, 512, JSON_THROW_ON_ERROR);
	}//end setUp()

	/**
	 * The one shipped flow on the lead schema.
	 *
	 * @return array<string, mixed>
	 */
	private function flow(): array {
		$flows = $this->fragment['components']['schemas']['lead']['configuration']['x-openregister-flows'];
		$this->assertCount(expectedCount: 1, haystack: $flows);

		return (array) $flows[0];
	}//end flow()

	/**
	 * The flow's nodes by id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function nodes(): array {
		$nodes = [];
		foreach ($this->flow()['nodes'] as $node) {
			$nodes[(string) $node['id']] = $node;
		}

		return $nodes;
	}//end nodes()

	/**
	 * The node types in the order the edges walk them, from the trigger.
	 *
	 * @return array<int, string>
	 */
	private function walk(): array {
		$nodes = $this->nodes();
		$next = [];
		foreach ($this->flow()['edges'] as $edge) {
			$this->assertArrayNotHasKey(key: $edge['from'], array: $next, message: 'the flow is one chain');
			$next[$edge['from']] = $edge['to'];
		}

		$types = [];
		$id = 'every-five-minutes';
		while ($id !== null) {
			$types[] = $nodes[$id]['type'];
			$id = ($next[$id] ?? null);
		}

		$this->assertCount(expectedCount: count($nodes), haystack: $types, message: 'every node is on the chain');

		return $types;
	}//end walk()

	/**
	 * The flow arrives disabled, per OpenRegister's adoption contract.
	 *
	 * @return void
	 */
	public function testTheFlowArrivesDisabled(): void {
		$this->assertFalse($this->flow()['enabled']);
		$this->assertSame('pipelinq', $this->flow()['app']);
	}//end testTheFlowArrivesDisabled()

	/**
	 * The flow runs on a schedule as a named account, and both cron fields agree.
	 *
	 * A schedule tries an unsent lead again on its next run, and does not act
	 * as the disabled pipelinq-system account that writes a website lead. A
	 * schedule may name only the account that switches it on, so it names the
	 * administrator.
	 *
	 * @return void
	 */
	public function testTheFlowRunsOnAScheduleAsANamedAccount(): void {
		$flow = $this->flow();
		$trigger = $this->nodes()['every-five-minutes'];

		$this->assertSame('schedule', $flow['trigger']);
		$this->assertSame('openregister.trigger-schedule', $trigger['type']);
		$this->assertSame('admin', $trigger['config']['runAs']);
		$this->assertSame($flow['cron'], $trigger['config']['cron']);
		$this->assertCount(5, preg_split('/\s+/', trim((string) $flow['cron'])) ?: []);
	}//end testTheFlowRunsOnAScheduleAsANamedAccount()

	/**
	 * The steps run in order: read, secret, mail, stamp, write, note, end, so only a lead whose mail was sent is stamped.
	 *
	 * @return void
	 */
	public function testTheStepsRunInOrder(): void {
		$this->assertSame(
			[
				'openregister.trigger-schedule',
				'openregister.object-read',
				SecretSettingNode::NODE_ID,
				MailAccountSendNode::NODE_ID,
				'openregister.set-fields',
				'openregister.object-write',
				'openregister.object-note',
				'openregister.end',
			],
			$this->walk()
		);
	}//end testTheStepsRunInOrder()

	/**
	 * Every step uses only keys its node reads, so publishing does not refuse the flow.
	 *
	 * @return void
	 */
	public function testEveryStepUsesOnlyKeysItsNodeReads(): void {
		foreach ($this->nodes() as $id => $node) {
			$this->assertArrayHasKey(key: $node['type'], array: self::KEYS, message: $id . ' uses an unknown node type');
			$unknown = array_diff(array_keys((array) $node['config']), self::KEYS[$node['type']]);
			$this->assertSame([], array_values($unknown), $id . ' uses keys its node does not read');
		}
	}//end testEveryStepUsesOnlyKeysItsNodeReads()

	/**
	 * The read finds demo-access leads with no answer yet, one item per lead.
	 *
	 * @return void
	 */
	public function testTheReadFindsUnansweredDemoAccessLeads(): void {
		$config = $this->nodes()['unanswered-requests']['config'];

		$this->assertSame('lead', $config['schema']);
		$this->assertSame(['source' => 'demo-access', 'autoReplySentAt' => 'IS NULL'], $config['filters']);
		$this->assertTrue($config['fanOut']);
	}//end testTheReadFindsUnansweredDemoAccessLeads()

	/**
	 * The mail goes from the Mail app mailbox to the address on the lead, and names the sign-in address and every account.
	 *
	 * OpenRegister's own mail step sends through the system mailer, so the flow must not use it.
	 *
	 * @return void
	 */
	public function testTheMailGoesToTheRequesterWithTheAccessDetails(): void {
		$mail = $this->nodes()['mail-access-details'];
		$config = $mail['config'];

		$this->assertSame(MailAccountSendNode::NODE_ID, $mail['type']);
		$this->assertNotContains('openregister.send-email', array_column($this->flow()['nodes'], 'type'));
		$this->assertSame('{{ submitterEmail }}', $config['to']);
		$this->assertStringContainsString('https://cloud.zuiddrecht.nl', $config['body']);
		$this->assertStringContainsString('{{ demoPassword }}', $config['body']);
		foreach (self::ACCOUNTS as $account) {
			$this->assertStringContainsString($account, $config['body']);
		}
	}//end testTheMailGoesToTheRequesterWithTheAccessDetails()

	/**
	 * The password comes from the secret setting, never from this file.
	 *
	 * The only place the mail says the password is the placeholder the secret
	 * step fills.
	 *
	 * @return void
	 */
	public function testThePasswordComesFromTheSecretSetting(): void {
		$secret = $this->nodes()['access-password']['config'];
		$this->assertSame(['setting' => 'demo_access_password', 'field' => 'demoPassword'], $secret);

		$body = (string) $this->nodes()['mail-access-details']['config']['body'];
		$this->assertSame(1, preg_match_all('/^Wachtwoord: (.*)$/m', $body, $lines));
		$this->assertSame(['{{ demoPassword }}'], $lines[1]);
	}//end testThePasswordComesFromTheSecretSetting()

	/**
	 * The secret leaves the items before the write, and the write stores only the answer time.
	 *
	 * @return void
	 */
	public function testThePasswordIsNeverWrittenToTheLead(): void {
		$nodes = $this->nodes();

		$this->assertSame(['demoPassword'], $nodes['stamp-and-forget-password']['config']['remove']);
		$this->assertSame(['autoReplySentAt' => '{{ autoReplySentAt }}'], $nodes['record-answer']['config']['fields']);
		$this->assertStringNotContainsString('demoPassword', (string) $nodes['note-on-lead']['config']['message']);
	}//end testThePasswordIsNeverWrittenToTheLead()

	/**
	 * The lead records when the answer was sent.
	 *
	 * @return void
	 */
	public function testTheLeadCarriesTheAnswerTime(): void {
		$property = $this->fragment['components']['schemas']['lead']['properties']['autoReplySentAt'];

		$this->assertSame('string', $property['type']);
		$this->assertSame('date-time', $property['format']);
		$this->assertArrayNotHasKey('default', $property);
		$this->assertSame(['now' => []], $this->nodes()['stamp-and-forget-password']['config']['compute']['autoReplySentAt']);
	}//end testTheLeadCarriesTheAnswerTime()

	/**
	 * The Dutch copy carries no em-dash or double dash.
	 *
	 * @return void
	 */
	public function testTheCopyHasNoEmDash(): void {
		$this->assertStringNotContainsString("\u{2014}", $this->raw);
		$this->assertStringNotContainsString(' -- ', $this->raw);
	}//end testTheCopyHasNoEmDash()
}//end class
