<?php

/**
 * Container double that serves a fixed set of services and records what was built.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Serves the services a listener resolves on demand, and remembers which ids
 * it was asked for, so a test can pin that a listener built nothing for an
 * object that is not its own.
 *
 * An id that is not in the map goes to the fallback container when one is given.
 */
class ServiceMapContainer implements ContainerInterface {
	/**
	 * The ids asked for, in order.
	 *
	 * @var array<int, string>
	 */
	public array $requested = [];

	/**
	 * Constructor.
	 *
	 * @param array<string, object>   $services The services by id.
	 * @param ContainerInterface|null $fallback Serves every other id.
	 */
	public function __construct(
		private readonly array $services,
		private readonly ?ContainerInterface $fallback=null,
	) {
	}//end __construct()

	/**
	 * The service for an id.
	 *
	 * @param string $id The service id.
	 *
	 * @return mixed
	 */
	public function get(string $id): mixed {
		$this->requested[] = $id;
		if (array_key_exists($id, $this->services) === true) {
			return $this->services[$id];
		}

		if ($this->fallback !== null) {
			return $this->fallback->get($id);
		}

		throw new RuntimeException('No service '.$id);
	}//end get()

	/**
	 * Whether an id can be served.
	 *
	 * @param string $id The service id.
	 *
	 * @return bool
	 */
	public function has(string $id): bool {
		return array_key_exists($id, $this->services) === true || ($this->fallback?->has($id) === true);
	}//end has()
}//end class
