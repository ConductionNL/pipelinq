<?php

/**
 * CallerResolver reads in system context for the mirror and as the agent for the panel.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Calls;

use OCA\Pipelinq\Service\Calls\CallerResolver;
use OCA\Pipelinq\Service\PhoneNormaliser;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The agent panel looks a caller up again with access checks on.
 */
#[CoversClass(\OCA\Pipelinq\Service\Calls\CallerResolver::class)]
#[UsesClass(\OCA\Pipelinq\Service\PhoneNormaliser::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class CallerResolverTest extends TestCase {
	/**
	 * App config values.
	 *
	 * @var array<string, string>
	 */
	private array $config = [
		'register' => 'reg-1',
		'client_schema' => 'sch-client',
		'contact_schema' => 'sch-contact',
		'ticket_schema' => 'sch-ticket',
		'default_country_code' => 'NL',
	];

	/**
	 * A resolver over this store.
	 *
	 * @param FakeObjectStore $store The store.
	 *
	 * @return CallerResolver The resolver.
	 */
	private function resolver(FakeObjectStore $store): CallerResolver {
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturnMap([['OCA\OpenRegister\Service\ObjectService', $store]]);
		$logger = new NullLogger();

		return new CallerResolver($appConfig, $container, new PhoneNormaliser($appConfig, $logger), $logger);
	}//end resolver()

	/**
	 * The mirror reads without access checks, the panel with them on; both find the same client and open ticket.
	 *
	 * @return void
	 */
	public function testThePanelReadsAsTheSignedInUserAndTheMirrorInSystemContext(): void {
		$store = new FakeObjectStore();
		$store->rows = [
			'c1' => ['id' => 'c1', '_schema' => 'sch-client', 'name' => 'Sanne de Vries', 'phone' => '06 12345678'],
			't1' => ['id' => 't1', '_schema' => 'sch-ticket', 'client' => 'c1', 'title' => 'Afvalpas', 'status' => 'new'],
			't2' => ['id' => 't2', '_schema' => 'sch-ticket', 'client' => 'c1', 'title' => 'Oud', 'status' => 'closed'],
		];
		$expected = [['type' => 'client', 'id' => 'c1', 'name' => 'Sanne de Vries', 'openTickets' => [['id' => 't1', 'title' => 'Afvalpas', 'status' => 'new']]]];

		$this->assertSame($expected, $this->resolver($store)->inPipelinq(e164: '+31612345678'));
		$this->assertSame([false], array_values(array_unique(array_column($store->calls, 'rbac'))), 'The mirror: system context.');

		$store->calls = [];
		$this->assertSame($expected, $this->resolver($store)->inPipelinqForSignedInUser(e164: '+31612345678'));
		$this->assertSame([true], array_values(array_unique(array_column($store->calls, 'rbac'))), 'The panel: access checks on.');
		$this->assertSame([true], array_values(array_unique(array_column($store->calls, 'multitenancy'))));
	}//end testThePanelReadsAsTheSignedInUserAndTheMirrorInSystemContext()
}//end class
