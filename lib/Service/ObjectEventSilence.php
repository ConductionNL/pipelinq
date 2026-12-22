<?php

/**
 * Pipelinq ObjectEventSilence.
 *
 * Says whether OpenRegister withholds the object events for a write.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/repair-steps/spec.md#requirement-existing-tasks-are-named-after-their-subject-without-telling-anyone
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;

/**
 * Whether a write made now reaches no notification, activity or listener.
 *
 * OpenRegister withholds `ObjectCreatedEvent` / `ObjectUpdatedEvent` for every
 * write made inside its system-operation scope (which
 * `ObjectService::runAsSystem()` enters): `MagicMapper::suppressLifecycleEvents()`
 * gates the dispatch itself. Notification rules, the activity publisher and
 * every app listener hang off that event, so withholding it is the only silent
 * path. `saveObject(silent: true)` is not: it skips the audit trail and the
 * inverse relations, and the event still fires.
 *
 * The scope is OpenRegister's `SystemOperationContextInterface`, resolved through
 * the container. An OpenRegister from before that contract still answers through
 * its static class. Both are named by string, because pipelinq does not
 * hard-depend on a given OpenRegister build. A build with neither, or without
 * the gate, answers "not silent", and the caller then writes nothing.
 *
 * @spec openspec/specs/repair-steps/spec.md#requirement-existing-tasks-are-named-after-their-subject-without-telling-anyone
 */
class ObjectEventSilence {
	/**
	 * OpenRegister's system-scope contract.
	 *
	 * @var string
	 */
	private const CONTRACT = 'OCA\OpenRegister\Kernel\Contracts\SystemOperationContextInterface';

	/**
	 * OpenRegister's system-scope class before the contract (static isActive()).
	 *
	 * @var string
	 */
	private const CONTEXT_CLASS = 'OCA\OpenRegister\Service\SystemOperationContext';

	/**
	 * The mapper that dispatches the object events.
	 *
	 * @var string
	 */
	private string $mapperClass = 'OCA\OpenRegister\Db\MagicMapper';

	/**
	 * The pre-contract scope class; a property for the same reason as the mapper.
	 *
	 * @var string
	 */
	private string $contextClass = self::CONTEXT_CLASS;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface|null $container Resolves OpenRegister's scope contract lazily; null leaves only the
	 *                                           pre-contract static class.
	 */
	public function __construct(
		private readonly ?ContainerInterface $container = null,
	) {
	}//end __construct()

	/**
	 * Whether this OpenRegister can withhold the object events at all.
	 *
	 * @return bool True when the system scope and the dispatch gate both exist.
	 *
	 * @spec openspec/specs/repair-steps/spec.md#requirement-existing-tasks-are-named-after-their-subject-without-telling-anyone
	 */
	public function isSupported(): bool {
		// Private methods count for method_exists() too. The class name is read from
		// a property, not a constant: phpstan resolves the test stub of
		// MagicMapper, which has no gate, and would call the check always false.
		return $this->scopeCheck() !== null
			&& method_exists($this->mapperClass, 'suppressLifecycleEvents') === true;
	}//end isSupported()

	/**
	 * Whether a write made right now has its object events withheld.
	 *
	 * @return bool True inside an active system scope on a build that gates the dispatch.
	 *
	 * @phpstan-impure The answer depends on OpenRegister's ambient scope, which changes between calls.
	 *
	 * @spec openspec/specs/repair-steps/spec.md#requirement-existing-tasks-are-named-after-their-subject-without-telling-anyone
	 */
	public function isActive(): bool {
		if ($this->isSupported() === false) {
			return false;
		}

		$check = $this->scopeCheck();

		return $check !== null && $check() === true;
	}//end isActive()

	/**
	 * The callable that answers whether OpenRegister's system scope is active, or null.
	 *
	 * @return callable|null The check.
	 */
	private function scopeCheck(): ?callable {
		$context = $this->contract();
		if ($context !== null) {
			return [$context, 'isActive'];
		}

		// OpenRegister from before the contract: isActive() is static there. On a
		// build where it is an instance method this is not callable, and the
		// contract above is the only answer.
		$legacy = [$this->contextClass, 'isActive'];
		$usable = class_exists($this->contextClass) === true && is_callable($legacy) === true;

		return match ($usable) {
			true => $legacy,
			false => null,
		};
	}//end scopeCheck()

	/**
	 * OpenRegister's scope service, when OpenRegister publishes the contract.
	 *
	 * @return object|null The service, or null.
	 */
	private function contract(): ?object {
		if ($this->canResolveContract() === false) {
			return null;
		}

		try {
			$context = $this->container->get(self::CONTRACT);
		} catch (ContainerExceptionInterface) {
			return null;
		}

		return match (is_a($context, self::CONTRACT)) {
			true => $context,
			false => null,
		};
	}//end contract()

	/**
	 * Whether there is a container to ask and OpenRegister publishes the contract.
	 *
	 * @return bool True when the contract can be looked up.
	 */
	private function canResolveContract(): bool {
		return $this->container !== null && interface_exists(self::CONTRACT) === true;
	}//end canResolveContract()
}//end class
