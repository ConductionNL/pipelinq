<?php

/**
 * CallerObjectReader: read pipelinq objects through OpenRegister, failing closed.
 *
 * One object by id or a filtered list, from this app's register and the schema
 * an app-config key names. Missing configuration, an unknown id or an
 * OpenRegister error all read as "nothing", so a guard built on it denies
 * rather than guesses. Existence is not authorization: OpenRegister answers a
 * read whatever `_rbac` says, so the caller still decides who may act (see
 * ObjectOwnerAccessPolicy).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/client-letters/spec.md#requirement-a-user-makes-a-letter-for-a-client-from-a-filinq-template-req-wlt-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Service\Support\ObjectEntityData;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\CallerObjectReaderInterface;
use OCP\IAppConfig;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads objects of this app's register, failing closed.
 *
 * @spec openspec/specs/client-letters/spec.md#requirement-a-user-makes-a-letter-for-a-client-from-a-filinq-template-req-wlt-001
 */
class CallerObjectReader implements CallerObjectReaderInterface
{

    use ObjectEntityData;

    /**
     * Constructor.
     *
     * @param ContainerInterface $container OpenRegister's ObjectService.
     * @param IAppConfig         $appConfig The register and schema ids.
     * @param LoggerInterface    $logger    Logger.
     * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
     */
    public function __construct(
        private readonly ContainerInterface $container,
        private readonly IAppConfig $appConfig,
        private readonly LoggerInterface $logger,
        private readonly RegisterResolverServiceInterface $registerResolver,
    ) {

    }//end __construct()

    /**
     * This app's register id, or '' when unconfigured.
     *
     * @return string The register id.
     *
     * @spec openspec/specs/client-letters/spec.md#requirement-a-user-makes-a-letter-for-a-client-from-a-filinq-template-req-wlt-001
     */
    #[Override]
    public function register(): string
    {
        return $this->registerResolver->resolve();

    }//end register()

    /**
     * One object's data, or null.
     *
     * @param string $id        The object id.
     * @param string $schemaKey The app config key holding the schema id, e.g. `client_schema`.
     *
     * @return array<string, mixed>|null The object's data.
     *
     * @spec openspec/specs/client-letters/spec.md#requirement-a-user-makes-a-letter-for-a-client-from-a-filinq-template-req-wlt-001
     */
    #[Override]
    public function read(string $id, string $schemaKey): ?array
    {
        return $this->readFromSchema(id: $id, schema: $this->schema(schemaKey: $schemaKey));

    }//end read()

    /**
     * The schema id an app config key holds, or '' when unconfigured.
     *
     * @param string $schemaKey The app config key, e.g. `client_schema`.
     *
     * @return string The schema id.
     *
     * @spec openspec/specs/client-letters/spec.md#requirement-a-user-makes-a-letter-for-a-client-from-a-filinq-template-req-wlt-001
     */
    #[Override]
    public function schema(string $schemaKey): string
    {
        return $this->appConfig->getValueString(AppIdentity::APP_ID, $schemaKey, '');

    }//end schema()

    /**
     * One object's data from a schema named by id or slug, or null.
     *
     * @param string $id     The object id.
     * @param string $schema The schema id or slug.
     *
     * @return array<string, mixed>|null The object's data.
     *
     * @spec openspec/specs/record-documents/spec.md#requirement-a-configured-record-type-has-a-document
     */
    #[Override]
    public function readFromSchema(string $id, string $schema): ?array
    {
        $register = $this->register();
        if ($register === '' || $schema === '' || $id === '') {
            return null;
        }

        try {
            $objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
            $object        = $objectService->find(id: $id, options: new ObjectFindOptions(register: $register, schema: $schema));
        } catch (Throwable $e) {
            $this->logger->warning(
                'Pipelinq: a read-guard refused an object',
                ['app' => AppIdentity::APP_ID, 'id' => $id, 'exception' => $e->getMessage()]
            );
            return null;
        }

        if ($object === null) {
            return null;
        }

        return self::data(object: $object);

    }//end readFromSchema()

}//end class
