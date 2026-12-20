<?php

/**
 * Scenario tests for the contacts-sync field mapping and linked-UID collection.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/contacts-sync/spec.md#requirement-vcard-field-mapping-completeness-v1
 * @spec openspec/specs/contacts-sync/spec.md#requirement-import-from-contacts-mvp
 * @spec openspec/specs/contacts-sync/spec.md#requirement-performance-for-large-address-books-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Service\ContactDataBuilder;
use OCA\Pipelinq\Service\ContactLinkedUidsService;
use OCA\Pipelinq\Service\ContactVcardPropertyBuilder;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The vCard mapping in both directions and the already-linked UID collection.
 */
class ContactsSyncScenarioTest extends TestCase {

	/**
	 * An app config answering from a fixed map.
	 *
	 * @param array<string, string> $values Key to value.
	 *
	 * @return IAppConfig
	 */
	private function appConfig(array $values): IAppConfig {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($values[$key] ?? $default)
		);

		return $appConfig;
	}//end appConfig()

	/**
	 * A contact person writes FN, EMAIL, TEL and ROLE, and ORG from its
	 * client, looked up through ObjectService by the client UUID.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contacts-sync/spec.md#requirement-vcard-field-mapping-completeness-v1
	 */
	public function testContactPersonFieldsMapToVcardProperties(): void {
		$client = new ObjectEntity();
		$client->setUuid('client-uuid-1');
		$client->setObject(['name' => 'Acme BV']);

		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->once())->method('find')->with(
			'client-uuid-1',
			$this->callback(
				callback: static fn (ObjectFindOptions $options): bool => $options->register === 'reg-1' && $options->schema === 'sch-client'
			)
		)->willReturn($client);

		$builder = new ContactVcardPropertyBuilder(
			appConfig: $this->appConfig(values: ['register' => 'reg-1', 'client_schema' => 'sch-client']),
			objectService: $objects
		);

		$properties = $builder->buildProperties(
			objData: [
				'name' => 'Jan Jansen',
				'email' => 'jan@acme.example',
				'phone' => '+31612345678',
				'role' => 'Inkoper',
				'client' => 'client-uuid-1',
			],
			objectType: 'contact'
		);

		$this->assertSame(
			expected: [
				'FN' => 'Jan Jansen',
				'EMAIL' => 'jan@acme.example',
				'TEL' => '+31612345678',
				'ROLE' => 'Inkoper',
				'ORG' => 'Acme BV',
			],
			actual: $properties
		);
	}//end testContactPersonFieldsMapToVcardProperties()

	/**
	 * Import maps FN, EMAIL, TEL, ORG and URL onto a client with the card's
	 * UID as contactsUid, picks person or organization from FN versus ORG,
	 * and maps ROLE (or TITLE without ROLE) onto a contact person's role.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contacts-sync/spec.md#requirement-import-from-contacts-mvp
	 * @spec openspec/specs/contacts-sync/spec.md#requirement-vcard-field-mapping-completeness-v1
	 */
	public function testImportMapsVcardPropertiesBackToPipelinqFields(): void {
		$builder = new ContactDataBuilder();
		$card = [
			'FN' => 'Jan Jansen',
			'EMAIL' => 'jan@acme.example',
			'TEL' => '+31612345678',
			'ORG' => 'Acme BV',
			'URL' => 'https://acme.example',
			'ROLE' => 'Inkoper',
			'TITLE' => 'Hoofd inkoop',
		];

		$client = $builder->buildClientImportData(ncContact: $card, uid: 'nc-uid-1');

		$this->assertSame(expected: 'Jan Jansen', actual: $client['name']);
		$this->assertSame(expected: 'jan@acme.example', actual: $client['email']);
		$this->assertSame(expected: '+31612345678', actual: $client['phone']);
		$this->assertSame(expected: ['Acme BV'], actual: $client['industry']);
		$this->assertSame(expected: 'https://acme.example', actual: $client['website']);
		$this->assertSame(expected: 'nc-uid-1', actual: $client['contactsUid']);
		$this->assertSame(expected: 'person', actual: $client['type']);

		$organization = $builder->buildClientImportData(ncContact: ['FN' => 'Acme BV', 'ORG' => 'Acme BV'], uid: 'nc-uid-2');
		$this->assertSame(expected: 'organization', actual: $organization['type']);

		$contact = $builder->buildContactImportData(ncContact: $card, uid: 'nc-uid-1', clientId: null);

		$this->assertSame(expected: 'Jan Jansen', actual: $contact['name']);
		$this->assertSame(expected: 'jan@acme.example', actual: $contact['email']);
		$this->assertSame(expected: '+31612345678', actual: $contact['phone']);
		$this->assertSame(expected: 'Inkoper', actual: $contact['role']);

		unset($card['ROLE']);
		$titled = $builder->buildContactImportData(ncContact: $card, uid: 'nc-uid-1', clientId: null);
		$this->assertSame(expected: 'Hoofd inkoop', actual: $titled['role']);
	}//end testImportMapsVcardPropertiesBackToPipelinqFields()

	/**
	 * The linked-UID collection asks at most 500 objects per type, clients
	 * then contacts, and merges the UIDs of both.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contacts-sync/spec.md#requirement-performance-for-large-address-books-enterprise
	 */
	public function testLinkedUidCollectionQueries500PerTypeAndMerges(): void {
		$asked = [];
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->exactly(count: 2))->method('findAll')->willReturnCallback(
			static function (array $config) use (&$asked): array {
				$asked[] = $config;
				return match ($config['filters']['schema']) {
					'sch-client' => [['contactsUid' => 'uid-client-1'], ['name' => 'not linked']],
					'sch-contact' => [['contactsUid' => 'uid-contact-1']],
				};
			}
		);

		$service = new ContactLinkedUidsService(
			appConfig: $this->appConfig(values: ['register' => 'reg-1', 'client_schema' => 'sch-client', 'contact_schema' => 'sch-contact']),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			objectService: $objects
		);

		$this->assertSame(expected: ['uid-client-1', 'uid-contact-1'], actual: $service->getLinkedContactsUids());
		$this->assertSame(
			expected: [
				['filters' => ['register' => 'reg-1', 'schema' => 'sch-client'], 'limit' => 500],
				['filters' => ['register' => 'reg-1', 'schema' => 'sch-contact'], 'limit' => 500],
			],
			actual: $asked
		);
	}//end testLinkedUidCollectionQueries500PerTypeAndMerges()
}//end class
