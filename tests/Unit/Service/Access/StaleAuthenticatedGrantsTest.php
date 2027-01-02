<?php

/**
 * Stale plain `authenticated` grants are taken out of the installed schemas.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Access
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/register-access/spec.md#requirement-pipelinqs-registers-are-closed-to-everybody-outside-the-staff
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Access;

use OCA\Pipelinq\Service\Access\StaleAuthenticatedGrants;
use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCA\Pipelinq\Service\ConfigFragmentValue;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The stale grant cleanup over blocks, doubles and the real shipped register.
 */
#[CoversClass(StaleAuthenticatedGrants::class)]
#[UsesClass(ConfigFileLoaderService::class)]
#[UsesClass(ConfigFragmentValue::class)]
class StaleAuthenticatedGrantsTest extends TestCase {

	private const STAFF = ['sales', 'user:pipelinq-system'];

	private const COLLABORATOR = ['group' => 'authenticated', 'match' => ['collaborators' => ['$contains' => '$userId']]];

	/**
	 * The schemas an older register opened to every signed-in account.
	 */
	private const CLOSED_SCHEMAS = ['ticket', 'lead', 'enquiry', 'channelMessage', 'channelConversation', 'messagingConsentRecord', 'savedReply'];

	/**
	 * The shared vocabularies the register opens to every signed-in account on purpose.
	 */
	private const OPEN_VOCABULARIES = ['partyFieldSet', 'partyIndicator', 'partyKind', 'product', 'productCategory'];

	/**
	 * Schema writes by slug.
	 *
	 * @var array<string, array<int, array>>
	 */
	public array $written = [];

	/**
	 * The plain grant goes from read, update, delete and export; create is left as it is.
	 *
	 * @return void
	 */
	public function testThePlainGrantGoesFromTheFourVerbs(): void {
		$installed = [
			'create' => ['sales', 'authenticated'],
			'read'   => ['sales', 'user:pipelinq-system', 'authenticated', self::COLLABORATOR],
			'update' => ['sales', 'authenticated'],
			'delete' => ['authenticated', 'sales'],
			'export' => ['sales', 'authenticated'],
		];
		$shipped   = [
			'create' => self::STAFF,
			'read'   => [...self::STAFF, self::COLLABORATOR],
			'update' => self::STAFF,
			'delete' => self::STAFF,
			'export' => self::STAFF,
		];

		$this->assertSame(
			[
				'create' => ['sales', 'authenticated'],
				'read'   => ['sales', 'user:pipelinq-system', self::COLLABORATOR],
				'update' => ['sales'],
				'delete' => ['sales'],
				'export' => ['sales'],
			],
			StaleAuthenticatedGrants::repaired(installed: $installed, shipped: $shipped, fallback: [])
		);
	}//end testThePlainGrantGoesFromTheFourVerbs()

	/**
	 * A verb whose shipped rules grant plain `authenticated` keeps it.
	 *
	 * @return void
	 */
	public function testAShippedPlainGrantIsKept(): void {
		$shipped   = ['read' => [...self::STAFF, 'authenticated'], 'export' => [...self::STAFF, 'authenticated']];
		$installed = $shipped + ['update' => ['sales', 'authenticated']];

		$this->assertSame(
			['read' => [...self::STAFF, 'authenticated'], 'export' => [...self::STAFF, 'authenticated'], 'update' => ['sales']],
			StaleAuthenticatedGrants::repaired(installed: $installed, shipped: $shipped, fallback: [])
		);
	}//end testAShippedPlainGrantIsKept()

	/**
	 * Conditional rules, `public`, service accounts and configured groups are never touched.
	 *
	 * @return void
	 */
	public function testOtherRulesAreUntouched(): void {
		$installed = [
			'read'   => ['public', 'zuiddrecht-kcc', 'kcc-lezen', self::COLLABORATOR],
			'update' => ['pipelinq-messaging-service', self::COLLABORATOR],
			'delete' => [['group' => 'authenticated', 'match' => ['handler' => '$userId']]],
		];

		$this->assertSame($installed, StaleAuthenticatedGrants::repaired(installed: $installed, shipped: ['read' => self::STAFF], fallback: []));
	}//end testOtherRulesAreUntouched()

	/**
	 * A verb that would be left empty gets the shipped rules, or the register's when the schema ships none.
	 *
	 * @return void
	 */
	public function testAVerbIsNeverLeftEmpty(): void {
		$installed = ['read' => ['authenticated'], 'update' => ['authenticated'], 'delete' => ['authenticated']];
		$shipped   = ['read' => self::STAFF, 'delete' => []];
		$register  = ['update' => ['sales'], 'delete' => self::STAFF];

		$this->assertSame(
			['read' => self::STAFF, 'update' => ['sales'], 'delete' => self::STAFF],
			StaleAuthenticatedGrants::repaired(installed: $installed, shipped: $shipped, fallback: $register)
		);
		$this->assertSame(
			['read' => ['sales']],
			StaleAuthenticatedGrants::repaired(installed: ['read' => ['authenticated']], shipped: [], fallback: [])
		);
	}//end testAVerbIsNeverLeftEmpty()

	/**
	 * The repair writes the whole schema back, keeps `required` and every other field, and a second run writes nothing.
	 *
	 * @return void
	 */
	public function testTheRepairWritesOnlyTheBlockAndIsIdempotent(): void {
		$ticket  = $this->schema('ticket', ['read' => ['sales', 'authenticated', self::COLLABORATOR], 'update' => ['authenticated'], 'create' => self::STAFF], ['title', 'client']);
		$enquiry = $this->schema('enquiry', ['read' => ['authenticated'], 'export' => ['sales', 'authenticated']], ['subject']);
		$product = $this->schema('product', ['read' => [...self::STAFF, 'authenticated'], 'update' => ['sales', 'authenticated']], ['name']);
		$grants  = $this->grants([1 => $ticket, 2 => $enquiry, 3 => $product]);

		$this->assertSame(3, $grants->drop());
		$this->assertSame(['read' => ['sales', self::COLLABORATOR], 'update' => self::STAFF, 'create' => self::STAFF], $ticket->authorization);
		$this->assertSame(['read' => self::STAFF, 'export' => ['sales']], $enquiry->authorization);
		$this->assertSame(['read' => [...self::STAFF, 'authenticated'], 'update' => ['sales']], $product->authorization);
		$this->assertSame(['title', 'client'], $ticket->required);
		$this->assertSame(['subject'], $enquiry->required);
		$this->assertSame('Ticket', $ticket->title);
		$this->assertCount(1, $this->written['ticket']);

		$this->assertSame(0, $grants->drop());
		$this->assertCount(1, $this->written['ticket']);
	}//end testTheRepairWritesOnlyTheBlockAndIsIdempotent()

	/**
	 * A schema that cannot be written is not counted, and the others are still repaired.
	 *
	 * @return void
	 */
	public function testAFailedWriteIsNotCounted(): void {
		$broken  = $this->schema('broken', ['read' => [...self::STAFF, 'authenticated']], ['title']);
		$enquiry = $this->schema('enquiry', ['read' => ['authenticated'], 'export' => ['sales', 'authenticated']], ['subject']);
		$grants  = $this->grants([1 => $broken, 2 => $enquiry]);

		$this->assertSame(1, $grants->drop());
		$this->assertArrayNotHasKey('broken', $this->written);
		$this->assertCount(1, $this->written['enquiry']);
	}//end testAFailedWriteIsNotCounted()

	/**
	 * A fresh install, holding exactly the shipped blocks, is written nothing.
	 *
	 * @return void
	 */
	public function testAFreshInstallIsANoOp(): void {
		$shipped = $this->components()['schemas'];
		$grants  = $this->grants([
			1 => $this->schema('ticket', $shipped['ticket']['authorization'], []),
			2 => $this->schema('product', $shipped['product']['authorization'], []),
			3 => $this->schema('segment', null, []),
		]);

		$this->assertSame(0, $grants->drop());
		$this->assertSame([], $this->written);
	}//end testAFreshInstallIsANoOp()

	/**
	 * Without OpenRegister the repair reports it and writes nothing.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterItReportsIt(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no openregister'));
		$loader = $this->createMock(ConfigFileLoaderService::class);
		$loader->method('loadConfigurationFile')->willReturn(['components' => []]);

		$grants = new StaleAuthenticatedGrants($loader, $container, $this->createMock(LoggerInterface::class));

		$this->assertSame(-1, $grants->drop());
	}//end testWithoutOpenRegisterItReportsIt()

	/**
	 * The merged shipped register never grants plain `authenticated` on the closed schemas.
	 *
	 * @return void
	 */
	public function testTheShippedRegisterKeepsTheClosedSchemasClosed(): void {
		$schemas = $this->realRegister()['schemas'];
		foreach (self::CLOSED_SCHEMAS as $slug) {
			$block = (array)($schemas[$slug]['authorization'] ?? []);
			foreach (StaleAuthenticatedGrants::VERBS as $verb) {
				$this->assertNotContains('authenticated', (array)($block[$verb] ?? []), $slug.'.'.$verb);
			}
		}
	}//end testTheShippedRegisterKeepsTheClosedSchemasClosed()

	/**
	 * Only the shared vocabularies ship plain `authenticated`, and the repair leaves every shipped block as it is.
	 *
	 * @return void
	 */
	public function testTheShippedRegisterIsLeftAsItIs(): void {
		$register = $this->realRegister();
		$open     = [];
		foreach ($register['schemas'] as $slug => $schema) {
			$block = ($schema['authorization'] ?? null);
			if (is_array($block) === false || $block === []) {
				continue;
			}

			foreach (StaleAuthenticatedGrants::VERBS as $verb) {
				if (in_array('authenticated', (array)($block[$verb] ?? []), true) === true) {
					$open[$slug] = true;
				}
			}

			$this->assertSame(
				$block,
				StaleAuthenticatedGrants::repaired(installed: $block, shipped: $block, fallback: $register['registers']['pipelinq']['authorization']),
				$slug
			);
		}

		$open = array_keys($open);
		sort($open);
		$this->assertSame(self::OPEN_VOCABULARIES, $open);
	}//end testTheShippedRegisterIsLeftAsItIs()

	/**
	 * Party kinds, products and the other shared vocabularies: every signed-in account may read and
	 * export them, and none outside the staff may create, update or delete them.
	 *
	 * @spec openspec/specs/register-access/spec.md#requirement-pipelinqs-registers-are-closed-to-everybody-outside-the-staff
	 *
	 * @return void
	 */
	public function testTheSharedVocabulariesAreReadableButNotWritableByEveryAccount(): void {
		$schemas = $this->realRegister()['schemas'];
		foreach (self::OPEN_VOCABULARIES as $slug) {
			$block = (array)($schemas[$slug]['authorization'] ?? []);
			$this->assertContains('authenticated', (array)($block['read'] ?? []), $slug.'.read');
			foreach (['create', 'update', 'delete'] as $verb) {
				$this->assertNotSame([], (array)($block[$verb] ?? []), $slug.'.'.$verb.' is left open');
				$this->assertNotContains('authenticated', (array)($block[$verb] ?? []), $slug.'.'.$verb);
			}
		}
	}//end testTheSharedVocabulariesAreReadableButNotWritableByEveryAccount()

	/**
	 * The real merged register's components.
	 *
	 * @return array<string, mixed>
	 */
	private function realRegister(): array {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 4));

		return (new ConfigFileLoaderService($appManager))->loadConfigurationFile()['components'];
	}//end realRegister()

	/**
	 * A small shipped register: ticket closed, product open to read, enquiry no longer shipped.
	 *
	 * @return array<string, mixed>
	 */
	private function components(): array {
		$staff = ['create' => self::STAFF, 'read' => self::STAFF, 'update' => self::STAFF, 'delete' => self::STAFF, 'export' => self::STAFF];

		return [
			'registers' => ['pipelinq' => ['authorization' => $staff]],
			'schemas'   => [
				'ticket'  => ['authorization' => ['create' => self::STAFF, 'read' => [...self::STAFF, self::COLLABORATOR], 'update' => self::STAFF]],
				'product' => ['authorization' => ['read' => [...self::STAFF, 'authenticated']]],
				'segment' => [],
			],
		];
	}//end components()

	/**
	 * The cleanup over doubles holding the given schemas in the `pipelinq` register.
	 *
	 * @param array<int, object> $schemas The schemas by id.
	 *
	 * @return StaleAuthenticatedGrants
	 */
	private function grants(array $schemas): StaleAuthenticatedGrants {
		$register = new class(array_keys($schemas)) {
			public function __construct(private array $ids) {
			}

			public function getSchemas(): array {
				return $this->ids;
			}
		};

		$registerMapper = new class($register) {
			public function __construct(private object $register) {
			}

			public function find(string|int $id, mixed ...$rest): object {
				if ($id !== 'pipelinq') {
					throw new RuntimeException('not found');
				}

				return $this->register;
			}
		};

		$schemaMapper = new class($schemas, $this) {
			public function __construct(private array $schemas, private object $test) {
			}

			public function find(string|int $id, mixed ...$rest): object {
				return $this->schemas[$id];
			}

			public function update(object $schema): object {
				if ($schema->getSlug() === 'broken') {
					throw new RuntimeException('database down');
				}

				$this->test->written[$schema->getSlug()][] = $schema->authorization;
				return $schema;
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => str_ends_with($id, 'RegisterMapper') ? $registerMapper : $schemaMapper
		);
		$loader = $this->createMock(ConfigFileLoaderService::class);
		$loader->method('loadConfigurationFile')->willReturn(['components' => $this->components()]);

		return new StaleAuthenticatedGrants($loader, $container, $this->createMock(LoggerInterface::class));
	}//end grants()

	/**
	 * A schema double with a block, a required list and a title.
	 *
	 * @param string     $slug          The slug.
	 * @param array|null $authorization The installed block.
	 * @param array      $required      The required properties.
	 *
	 * @return object
	 */
	private function schema(string $slug, ?array $authorization, array $required): object {
		return new class($slug, $authorization, $required) {
			public string $title;

			public function __construct(public string $slug, public ?array $authorization, public array $required) {
				$this->title = ucfirst($slug);
			}

			public function getSlug(): string {
				return $this->slug;
			}

			public function getAuthorization(): ?array {
				return $this->authorization;
			}

			public function setAuthorization(?array $authorization): void {
				$this->authorization = $authorization;
			}
		};
	}//end schema()
}//end class
