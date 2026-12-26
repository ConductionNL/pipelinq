<?php

/**
 * Pipelinq ClientCustomFieldService.
 *
 * Keeps the custom client fields an admin manages on Algemeen > Eigen
 * klantvelden (board PqAdmin) and puts them where they live: properties of
 * the client schema in OpenRegister. The client pages read the schema and
 * show every property pipelinq does not ship.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\ClientFields
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\ClientFields;

use OCA\Pipelinq\BackgroundJob\ClientCustomFieldPurgeJob;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\ClientCustomFieldServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Override;
use Throwable;

/**
 * Lists, adds, edits and deletes the fields; counts and clears their values.
 *
 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
 */
class ClientCustomFieldService implements ClientCustomFieldServiceInterface {
	/**
	 * The register the clients live in.
	 *
	 * @var string
	 */
	public const REGISTER = 'pipelinq';

	/**
	 * The client schema.
	 *
	 * @var string
	 */
	public const SCHEMA = 'client';

	/**
	 * OpenRegister's rematerialiser: resolves the register and schema.
	 *
	 * @var string
	 */
	private const REMATERIALISER = 'OCA\\OpenRegister\\Service\\Calculation\\CalculationRematerialiser';

	/**
	 * OpenRegister's schema mapper.
	 *
	 * @var string
	 */
	private const SCHEMA_MAPPER = 'OCA\\OpenRegister\\Db\\SchemaMapper';

	/**
	 * OpenRegister's object service.
	 *
	 * @var string
	 */
	private const OBJECT_SERVICE = 'OCA\\OpenRegister\\Service\\ObjectService';

	/**
	 * The field rules.
	 *
	 * @var ClientCustomFields
	 */
	private ClientCustomFields $rules;

	/**
	 * Finds the clients with a value in a field and empties it.
	 *
	 * @var ClientFieldValues
	 */
	private ClientFieldValues $values;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig         $appConfig The app config.
	 * @param ContainerInterface $container Resolves OpenRegister's services.
	 * @param IJobList           $jobList   Queues the clearing of a deleted field.
	 * @param LoggerInterface    $logger    The logger.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ContainerInterface $container,
		private readonly IJobList $jobList,
		private readonly LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
		$this->rules  = new ClientCustomFields();
		$this->values = new ClientFieldValues(logger: $logger);
	}//end __construct()

	/**
	 * The stored fields.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	#[Override]
	public function fields(): array {
		return $this->rules->fromStored(
			stored: $this->appConfig->getValueString(AppIdentity::APP_ID, ClientCustomFields::KEY, '')
		);
	}//end fields()

	/**
	 * Add a field: refused when invalid or when its key is taken; the schema is written first.
	 *
	 * @param array<string, mixed> $data The submitted field.
	 *
	 * @return array<string, mixed> The field as stored.
	 *
	 * @throws ClientCustomFieldException When refused (400, 409) or the schema cannot be saved (503).
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	#[Override]
	public function add(array $data): array {
		$field = $this->checked(data: $data);
		$schema = $this->clientSchema();
		$properties = (array) ($schema->getProperties() ?? []);
		if (array_key_exists($field['key'], $properties) === true) {
			throw new ClientCustomFieldException(message: 'The client schema already has a field with this name.', httpStatus: 409);
		}

		$fields = $this->fields();
		$fields[] = $field;
		$this->writeSchema(schema: $schema, properties: $this->rules->withFields(properties: $properties, fields: [$field]));
		$this->store(fields: $fields);
		return $field;
	}//end add()

	/**
	 * Edit a field; its key stays, so the values stored under it stay.
	 *
	 * @param string               $key  The field's key.
	 * @param array<string, mixed> $data The submitted field.
	 *
	 * @return array<string, mixed> The field as stored.
	 *
	 * @throws ClientCustomFieldException When unknown (404), refused (400) or the schema cannot be saved (503).
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	#[Override]
	public function update(string $key, array $data): array {
		$fields = $this->fields();
		$index = $this->indexOf(fields: $fields, key: $key);
		$field = array_merge($this->checked(data: $data), ['key' => $key]);
		$fields[$index] = $field;

		$schema = $this->clientSchema();
		$properties = (array) ($schema->getProperties() ?? []);
		$this->writeSchema(schema: $schema, properties: $this->rules->withFields(properties: $properties, fields: [$field]));
		$this->store(fields: $fields);
		return $field;
	}//end update()

	/**
	 * How many clients have a value in a field.
	 *
	 * @param string $key The field's key.
	 *
	 * @return integer
	 *
	 * @throws ClientCustomFieldException When unknown (404) or OpenRegister is missing (503).
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
	 */
	#[Override]
	public function usage(string $key): int {
		$this->indexOf(fields: $this->fields(), key: $key);
		return count($this->values->carriers(objects: $this->objectService(), key: $key));
	}//end usage()

	/**
	 * Delete a field: off the schema, out of the list, and a job clears its values as the administrator.
	 *
	 * @param string $key    The field's key.
	 * @param string $userId The administrator deleting it.
	 *
	 * @return array{key: string, purge: string} `purge` is `queued`.
	 *
	 * @throws ClientCustomFieldException When unknown (404) or the schema cannot be saved (503).
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
	 */
	#[Override]
	public function remove(string $key, string $userId): array {
		$fields = $this->fields();
		$index = $this->indexOf(fields: $fields, key: $key);
		array_splice($fields, $index, 1);

		$schema = $this->clientSchema();
		$properties = (array) ($schema->getProperties() ?? []);
		unset($properties[$key]);
		$this->writeSchema(schema: $schema, properties: $properties);
		$this->store(fields: $fields);

		$this->jobList->add(ClientCustomFieldPurgeJob::class, ['key' => $key, 'userId' => $userId]);
		return ['key' => $key, 'purge' => 'queued'];
	}//end remove()

	/**
	 * Empty a deleted field on every client that has a value in it.
	 *
	 * A field that is in the list again (deleted and added back before the
	 * job ran) keeps its values.
	 *
	 * @param string $key The deleted field's key.
	 *
	 * @return integer How many clients were cleared.
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
	 */
	#[Override]
	public function purge(string $key): int {
		foreach ($this->fields() as $field) {
			if ($field['key'] === $key) {
				return 0;
			}
		}

		$objects = $this->objectService();
		$cleared = 0;
		foreach ($this->values->carriers(objects: $objects, key: $key) as $row) {
			$cleared += (int) $this->values->clearOne(objects: $objects, row: $row, key: $key);
		}

		return $cleared;
	}//end purge()

	/**
	 * A submitted field, checked and normalised.
	 *
	 * @param array<string, mixed> $data The submitted field.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws ClientCustomFieldException With 400 when refused.
	 */
	private function checked(array $data): array {
		$reason = $this->rules->refusal(data: $data);
		if ($reason !== null) {
			throw new ClientCustomFieldException(message: $reason, httpStatus: 400);
		}

		return $this->rules->normalise(data: $data);
	}//end checked()

	/**
	 * Where a key sits in the list.
	 *
	 * @param array<int, array<string, mixed>> $fields The fields.
	 * @param string                           $key    The key.
	 *
	 * @return integer
	 *
	 * @throws ClientCustomFieldException With 404 when no field has the key.
	 */
	private function indexOf(array $fields, string $key): int {
		foreach ($fields as $index => $field) {
			if ($field['key'] === $key) {
				return $index;
			}
		}

		throw new ClientCustomFieldException(message: 'This field does not exist.', httpStatus: 404);
	}//end indexOf()

	/**
	 * Store the list.
	 *
	 * @param array<int, array<string, mixed>> $fields The fields.
	 *
	 * @return void
	 */
	private function store(array $fields): void {
		$this->appConfig->setValueString(
			AppIdentity::APP_ID,
			ClientCustomFields::KEY,
			(string) json_encode(array_values($fields), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
		);
	}//end store()

	/**
	 * The client schema, as OpenRegister's rematerialiser resolves it.
	 *
	 * @return object
	 *
	 * @throws ClientCustomFieldException With 503 when Pipelinq is not configured or OpenRegister is missing.
	 */
	private function clientSchema(): object {
		$register = $this->registerResolver->resolve();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'client_schema', '');
		if ($register === '' || $schema === '') {
			throw new ClientCustomFieldException(message: 'The client schema is not configured yet.', httpStatus: 503);
		}

		try {
			return $this->container->get(self::REMATERIALISER)->table(register: $register, schema: $schema)->schema;
		} catch (Throwable $e) {
			$this->logger->warning('ClientCustomFieldService: client schema not found', ['exception' => $e->getMessage()]);
			throw new ClientCustomFieldException(message: 'The client schema cannot be found in OpenRegister.', httpStatus: 503);
		}
	}//end clientSchema()

	/**
	 * Save the client schema with these properties.
	 *
	 * @param object               $schema     The client schema.
	 * @param array<string, mixed> $properties The properties.
	 *
	 * @return void
	 *
	 * @throws ClientCustomFieldException With 503 when the schema cannot be saved.
	 */
	private function writeSchema(object $schema, array $properties): void {
		$schema->setProperties($properties);
		try {
			$this->container->get(self::SCHEMA_MAPPER)->update($schema);
		} catch (Throwable $e) {
			$this->logger->warning('ClientCustomFieldService: client schema not saved', ['exception' => $e->getMessage()]);
			throw new ClientCustomFieldException(message: 'The client schema could not be updated.', httpStatus: 503);
		}
	}//end writeSchema()

	/**
	 * OpenRegister's ObjectService.
	 *
	 * @return object
	 *
	 * @throws ClientCustomFieldException With 503 when OpenRegister is missing.
	 */
	private function objectService(): object {
		try {
			return $this->container->get(self::OBJECT_SERVICE);
		} catch (Throwable $e) {
			throw new ClientCustomFieldException(message: 'OpenRegister is not available.', httpStatus: 503);
		}
	}//end objectService()
}//end class
