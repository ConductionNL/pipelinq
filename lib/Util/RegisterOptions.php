<?php

/**
 * Pipelinq RegisterOptions.
 *
 * Builds the OpenRegister call arguments (find options, save options,
 * deletion) for one register, so callers do not each nest the value objects.
 *
 * @category Util
 * @package  OCA\Pipelinq\Util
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
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Util;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy;
use OCP\IUser;

/**
 * Factory for OpenRegister find, save and delete arguments in one register.
 *
 * @spec exclude infrastructure utility with no feature requirement of its own; it is
 *   exercised through the features that call it
 */
final class RegisterOptions {

	/**
	 * Constructor.
	 *
	 * @param string $register The register slug every argument targets.
	 */
	public function __construct(
		private readonly string $register,
	) {
	}//end __construct()

	/**
	 * Find options for a schema in the register.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return ObjectFindOptions
	 *
	 * @spec exclude infrastructure utility with no feature requirement of its own; it is
	 *   exercised through the features that call it
	 */
	public function findOptions(string $schema): ObjectFindOptions {
		return new ObjectFindOptions(register: $this->register, schema: $schema);
	}//end findOptions()

	/**
	 * Save options that target a schema in the register; with a uuid, the
	 * save updates that object.
	 *
	 * @param string      $schema The schema slug.
	 * @param string|null $uuid   The id of the object to update, or null to create.
	 *
	 * @return ObjectSaveOptions
	 *
	 * @spec exclude infrastructure utility with no feature requirement of its own; it is
	 *   exercised through the features that call it
	 */
	public function saveOptions(string $schema, ?string $uuid=null): ObjectSaveOptions {
		return new ObjectSaveOptions(target: new ObjectFindTarget(register: $this->register, schema: $schema), uuid: $uuid);
	}//end saveOptions()

	/**
	 * Save options for a silent update of an existing object on the acting
	 * user's behalf: no audit trail entry and no events, as a backfill needs.
	 *
	 * @param string     $schema The schema slug.
	 * @param string     $uuid   The id of the object to update.
	 * @param IUser|null $actor  The user the save acts as, or null for the session user.
	 *
	 * @return ObjectSaveOptions
	 *
	 * @spec exclude infrastructure utility with no feature requirement of its own; it is
	 *   exercised through the features that call it
	 */
	public function silentUpdate(string $schema, string $uuid, ?IUser $actor): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $this->register, schema: $schema),
			uuid: $uuid,
			policy: new SavePolicy(silent: true),
			actor: new SaveActor(currentUser: $actor)
		);
	}//end silentUpdate()

	/**
	 * The (soft) deletion of one object of a schema in the register.
	 *
	 * @param string $uuid   The object id.
	 * @param string $schema The schema slug.
	 *
	 * @return ObjectDeletion
	 *
	 * @spec exclude infrastructure utility with no feature requirement of its own; it is
	 *   exercised through the features that call it
	 */
	public function deletion(string $uuid, string $schema): ObjectDeletion {
		return new ObjectDeletion(uuid: $uuid, target: new ObjectFindTarget(register: $this->register, schema: $schema));
	}//end deletion()

	/**
	 * The permanent deletion of one object of a schema in the register.
	 *
	 * @param string $uuid   The object id.
	 * @param string $schema The schema slug.
	 *
	 * @return ObjectDeletion
	 *
	 * @spec exclude infrastructure utility with no feature requirement of its own; it is
	 *   exercised through the features that call it
	 */
	public function permanentDeletion(string $uuid, string $schema): ObjectDeletion {
		return new ObjectDeletion(
			uuid: $uuid,
			target: new ObjectFindTarget(register: $this->register, schema: $schema),
			permanent: true
		);
	}//end permanentDeletion()
}//end class
