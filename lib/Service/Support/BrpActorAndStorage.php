<?php

/**
 * Pipelinq BrpActorAndStorage.
 *
 * Resolves the caller's lookup role and saves BRP lookup records for its host class.
 *
 * @category Util
 * @package  OCA\Pipelinq\Service\Support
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

namespace OCA\Pipelinq\Service\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use Throwable;

/**
 * Resolves the caller's lookup role and saves BRP lookup records for its host class.
 *
 * The host class provides a `$registerResolver` property that finds the configured register.
 *
 * @property-read \OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface $registerResolver
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait BrpActorAndStorage {

	/**
	 * Determine the actor's role for BRP lookups.
	 *
	 * Admins are always authorised. Other users must be a member of an allowed group
	 * (configurable via `brp.allowed_groups` app-config).
	 *
	 * @param string $actor User UID.
	 *
	 * @return string|null Role label or null when unauthorised.
	 */
	private function resolveActorRole(string $actor): ?string {
		if ($this->groupManager->isAdmin($actor) === true) {
			return 'beheerder';
		}

		$allowed = $this->allowedLookupGroups();

		$user = $this->userSession->getUser();
		if ($user === null) {
			return null;
		}

		return $this->firstMemberGroup(user: $user, groupIds: $allowed);
	}//end resolveActorRol()

	/**
	 * The groups whose members may use the BRP: `brp.allowed_groups` when it
	 * is set, otherwise the default groups.
	 *
	 * @return array<int|string, string>
	 */
	private function allowedLookupGroups(): array {
		$configured = $this->appConfig->getValueString(
			AppIdentity::APP_ID,
			'brp.allowed_groups',
			''
		);
		if ($configured === '') {
			return self::DEFAULT_ALLOWED_GROUPS;
		}

		return array_filter(array_map('trim', explode(',', $configured)));
	}//end allowedLookupGroups()

	/**
	 * The first of the groups that exists and has the user as a member.
	 *
	 * @param \OCP\IUser               $user     The session user.
	 * @param array<int|string, string> $groupIds The allowed groups, in order.
	 *
	 * @return string|null The group id, or null when the user is in none.
	 */
	private function firstMemberGroup(\OCP\IUser $user, array $groupIds): ?string {
		foreach ($groupIds as $groupId) {
			$group = $this->groupManager->get($groupId);
			if ($group !== null && $group->inGroup($user) === true) {
				return $groupId;
			}
		}

		return null;
	}//end firstMemberGroup()

	/**
	 * Persist a brpLookupVerzoek record.
	 *
	 * @param array<string,mixed> $request The lookup-verzoek payload to persist.
	 *
	 * @return array<string,mixed>
	 */
	private function saveLookupRequest(array $request): array {
		$register = $this->registerResolver->resolve();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'brpLookupVerzoek_schema', '');
		if ($register === '' || $schema === '') {
			return $request;
		}

		try {
			$saved = $this->getObjectService()->saveObject(
				object: $request,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
			);
			return $this->savedOrFallback(saved: $saved, fallback: $request);
		} catch (Throwable $e) {
			$this->logger->error('lookupVerzoek save failed', ['error' => $e->getMessage()]);
			return $request;
		}
	}//end saveLookupVerzoek()

	/**
	 * Persist a brpPersoon record.
	 *
	 * @param array<string,mixed> $person The BRP-persoon payload to persist.
	 *
	 * @return array<string,mixed>
	 */
	private function saveBrpPerson(array $person): array {
		$register = $this->registerResolver->resolve();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'brpPersoon_schema', '');
		$uuidRef = $this->uuidRefOf(person: $person);
		if ($register === '' || $schema === '') {
			return $person;
		}

		try {
			$saved = $this->getObjectService()->saveObject(
				object: $person,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $register, schema: $schema),
					uuid: $uuidRef
				)
			);
			return $this->savedOrFallback(saved: $saved, fallback: $person);
		} catch (Throwable $e) {
			$this->logger->error('brpPersoon save failed', ['error' => $e->getMessage()]);
			return $person;
		}//end try
	}//end saveBrpPersoon()

	/**
	 * The person's own id to save it under, or null for a new person.
	 *
	 * @param array<string,mixed> $person The BRP-persoon payload.
	 *
	 * @return string|null
	 */
	private function uuidRefOf(array $person): string|null {
		$uuid = (string)($person['@self']['id'] ?? $person['id'] ?? '');

		$uuidRef = null;
		if ($uuid !== '') {
			$uuidRef = $uuid;
		}

		return $uuidRef;
	}//end uuidRefOf()

	/**
	 * An object-service answer as an array, or the fallback when it has no array shape.
	 *
	 * @param mixed               $saved    The object service's return value.
	 * @param array<string,mixed> $fallback The array returned otherwise.
	 *
	 * @return array<string,mixed>
	 */
	private function savedOrFallback(mixed $saved, array $fallback): array {
		if (is_array($saved) === true) {
			return $saved;
		}

		if (method_exists($saved, 'jsonSerialize') === true) {
			return (array)$saved->jsonSerialize();
		}

		return $fallback;
	}//end savedOrFallback()
}//end trait
