<?php

/**
 * Permission ask
 *
 * One hasPermission() question exactly as the caller put it, as OpenRegister
 * main's PermissionHandler takes it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;

/**
 * One hasPermission() question.
 */
final class PermissionAsk {

	/**
	 * The user id as given.
	 *
	 * @var string|null
	 */
	public ?string $userId = null;

	/**
	 * The object owner, for the owner bypass.
	 *
	 * @var string|null
	 */
	public ?string $objectOwner = null;

	/**
	 * The object the question is about.
	 *
	 * @var ObjectEntity|null
	 */
	public ?ObjectEntity $object = null;

	/**
	 * The register written to: the object's, else the one the caller named.
	 *
	 * @var string|null
	 */
	public ?string $register = null;

	/**
	 * Start a question.
	 *
	 * @param Schema $schema The schema asked about
	 * @param string $action The action asked for
	 */
	public function __construct(
		public readonly Schema $schema,
		public readonly string $action,
	) {
	}//end __construct()

	/**
	 * Name who asks and who owns the object.
	 *
	 * @param string|null $userId      The user id as given
	 * @param string|null $objectOwner The object owner
	 *
	 * @return self
	 */
	public function askedBy(?string $userId, ?string $objectOwner): self {
		$this->userId = $userId;
		$this->objectOwner = $objectOwner;

		return $this;
	}//end askedBy()

	/**
	 * Name the object and the register.
	 *
	 * @param ObjectEntity|null $object   The object, or null for a schema-level question
	 * @param string|null       $register The register a question without one on its object names
	 *
	 * @return self
	 */
	public function about(?ObjectEntity $object, ?string $register): self {
		$this->object = $object;
		$this->register = ($object?->getRegister() ?? $register);

		return $this;
	}//end about()
}//end class
