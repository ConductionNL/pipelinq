<?php

/**
 * A contactmoment linked to a client and a request, against the ticket schema and the manifest.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.pipelinq.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @spec openspec/specs/contactmomenten/spec.md#scenario-create-a-contactmoment-linked-to-a-client-and-request
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCA\Pipelinq\Service\TicketService;
use OCP\App\IAppManager;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A contactmoment is a ticket with `ticketType` interaction. It stores its
 * client as `client` and its request as `parentTicket` (the request is a
 * ticket too), and the client and request detail pages list the interactions
 * that point at them.
 */
#[CoversClass(\OCA\Pipelinq\Service\ConfigFileLoaderService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ConfigFragmentValue::class)]
class ContactmomentLinksSchemaTest extends TestCase {

	/**
	 * The keywords of a property a standard JSON Schema validator understands.
	 *
	 * @var array<int, string>
	 */
	private const KEYWORDS = ['type', 'enum', 'format', 'pattern', 'minLength', 'maxLength'];

	/**
	 * The app root.
	 *
	 * @return string The path.
	 */
	private static function root(): string {
		return dirname(path: __DIR__, levels: 3);
	}//end root()

	/**
	 * The ticket schema as the import composes it.
	 *
	 * @return array<string, mixed> The schema.
	 */
	private function ticketSchema(): array {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getAppPath')->willReturn(self::root());

		$register = (new ConfigFileLoaderService(appManager: $appManager))->loadConfigurationFile();
		$schema   = ($register['components']['schemas']['ticket'] ?? null);
		$this->assertIsArray(actual: $schema, message: 'The ticket schema was not read.');

		return $schema;
	}//end ticketSchema()

	/**
	 * The filters of the ticket lists on a manifest page.
	 *
	 * @param string $pageId The page.
	 *
	 * @return array<int, array<string, mixed>> The filters.
	 */
	private function ticketListFilters(string $pageId): array {
		$manifest = json_decode(json: (string)file_get_contents(filename: self::root().'/src/manifest.json'), associative: true);
		$pages    = array_values(array: array_filter(array: $manifest['pages'], callback: static fn (array $page): bool => $page['id'] === $pageId));
		$this->assertCount(expectedCount: 1, haystack: $pages, message: "page {$pageId}");

		$filters = [];
		$walk = static function (mixed $node) use (&$walk, &$filters): void {
			if (is_array(value: $node) === false) {
				return;
			}

			if (($node['schema'] ?? null) === 'ticket' && is_array(value: ($node['filter'] ?? null)) === true) {
				$filters[] = $node['filter'];
			}

			foreach ($node as $child) {
				$walk($child);
			}
		};
		$walk($pages[0]);

		return $filters;
	}//end ticketListFilters()

	/**
	 * Whether a page has a ticket list of interactions filtered on the given field equal to the page's object.
	 *
	 * @param string $pageId The page.
	 * @param string $field  The reference field.
	 *
	 * @return bool Whether it has one.
	 */
	private function listsInteractionsBy(string $pageId, string $field): bool {
		foreach ($this->ticketListFilters(pageId: $pageId) as $filter) {
			if (($filter['ticketType'] ?? null) === TicketService::TYPE_CONTACTMOMENT && ($filter[$field] ?? null) === '@objectId') {
				return true;
			}
		}

		return false;
	}//end listsInteractionsBy()

	/**
	 * A contactmoment with a client and a request validates, and both references are declared as UUIDs.
	 *
	 * @return void
	 */
	public function testBothReferencesAreStored(): void {
		$schema  = $this->ticketSchema();
		$payload = [
			'ticketType'   => TicketService::TYPE_CONTACTMOMENT,
			'title'        => 'Status update bouwvergunning',
			'channel'      => 'email',
			'client'       => '7f3a1c2e-0b4d-4e5f-8a9b-1c2d3e4f5a6b',
			'parentTicket' => '0d9e8f7a-6b5c-4d3e-9f1a-2b3c4d5e6f7a',
		];

		$properties = [];
		foreach (array_keys($payload) as $key) {
			$this->assertArrayHasKey(key: $key, array: $schema['properties'], message: "'{$key}' must be declared or storage drops it");
			$properties[$key] = array_intersect_key($schema['properties'][$key], array_flip(array: self::KEYWORDS));
		}

		$this->assertSame(expected: 'uuid', actual: $properties['client']['format']);
		$this->assertSame(expected: 'uuid', actual: $properties['parentTicket']['format']);

		$jsonSchema = json_decode(json: (string)json_encode(value: ['type' => 'object', 'required' => $schema['required'], 'properties' => $properties]));
		$result     = (new Validator())->validate(json_decode(json: (string)json_encode(value: $payload)), $jsonSchema);
		$this->assertTrue(condition: $result->isValid(), message: (string)json_encode(value: $result->error()?->args()));
	}//end testBothReferencesAreStored()

	/**
	 * The client page lists the interactions of the client, the request page those of the request.
	 *
	 * @return void
	 */
	public function testTheClientAndTheRequestListTheContactmoment(): void {
		$this->assertTrue(
			condition: $this->listsInteractionsBy(pageId: 'ClientDetail', field: 'client'),
			message: 'the client page lists its contactmomenten'
		);
		$this->assertTrue(
			condition: $this->listsInteractionsBy(pageId: 'TicketDetail', field: 'parentTicket'),
			message: 'the request page lists its contactmomenten'
		);
		$this->assertFalse(
			condition: $this->listsInteractionsBy(pageId: 'TicketDetail', field: 'client'),
			message: 'the request page does not list the client\'s other contactmomenten'
		);
	}//end testTheClientAndTheRequestListTheContactmoment()
}//end class
