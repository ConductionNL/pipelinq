<?php

/**
 * Behavioural tests for the BrpActorAndStorage trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Support\BrpActorAndStorage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The lookup role of a caller and the saving of BRP lookup records.
 */
#[CoversClass(\OCA\Pipelinq\Service\Support\BrpActorAndStorage::class)]
class BrpActorAndStorageTest extends TestCase {

	/**
	 * Build a host with fake group manager, session, config, logger and object service.
	 *
	 * @param array<string, string>   $config   App config values by key.
	 * @param array<int, string>      $admins   User ids that are admin.
	 * @param array<int, string>      $memberOf Group ids the session user belongs to.
	 * @param bool                    $user     Whether there is a session user.
	 * @param mixed                   $answer   What saveObject answers, or an Exception to throw.
	 *
	 * @return object The host.
	 */
	private function host(array $config = [], array $admins = [], array $memberOf = [], bool $user = true, mixed $answer = []): object {
		$sessionUser = ($user === true) ? $this->createMock(\OCP\IUser::class) : null;
		return new class($config, $admins, $memberOf, $sessionUser, $answer) {
			use BrpActorAndStorage;

			private const DEFAULT_ALLOWED_GROUPS = ['default-a', 'default-b'];

			/** @var array<int, array<string, mixed>> */
			public array $saved = [];

			/** @var array<int, string> */
			public array $errors = [];

			public object $groupManager;

			public object $userSession;

			public object $appConfig;

			public object $registerResolver;

			public object $logger;

			private object $objectService;

			/**
			 * @param array<string, string> $config   The config.
			 * @param array<int, string>    $admins   The admins.
			 * @param array<int, string>    $memberOf The groups of the user.
			 * @param bool                  $user     Whether there is a user.
			 * @param mixed                 $answer   The saveObject answer.
			 */
			public function __construct(array $config, array $admins, array $memberOf, ?\OCP\IUser $user, mixed $answer) {
				$self = $this;
				$this->groupManager = new class($admins, $memberOf) {
					public function __construct(private array $admins, private array $memberOf) {
					}

					public function isAdmin(string $uid): bool {
						return in_array($uid, $this->admins, true);
					}

					public function get(string $id): ?object {
						if ($id === 'missing') {
							return null;
						}

						$member = in_array($id, $this->memberOf, true);
						return new class($member) {
							public function __construct(private bool $member) {
							}

							public function inGroup(object $user): bool {
								return $this->member;
							}
						};
					}
				};
				$this->userSession = new class($user) {
					public function __construct(private ?\OCP\IUser $user) {
					}

					public function getUser(): ?\OCP\IUser {
						return $this->user;
					}
				};
				$this->appConfig = new class($config) {
					public function __construct(private array $config) {
					}

					public function getValueString(string $app, string $key, string $default = ''): string {
						return ($this->config[$key] ?? $default);
					}
				};
				$this->registerResolver = new ConfigRegisterResolver(appConfig: $this->appConfig);
				$this->logger = new class($self) {
					public function __construct(private object $host) {
					}

					public function error(string $message, array $context = []): void {
						$this->host->errors[] = $message;
					}
				};
				$this->objectService = new class($self, $answer) {
					public function __construct(private object $host, private mixed $answer) {
					}

					public function saveObject(array $object, mixed $options): mixed {
						$this->host->saved[] = ['object' => $object, 'uuid' => $options->uuid ?? null];
						if ($this->answer instanceof \Throwable) {
							throw $this->answer;
						}

						return $this->answer;
					}
				};
			}

			/** @return object */
			private function getObjectService(): object {
				return $this->objectService;
			}

			/**
			 * @param string $method  The method.
			 * @param mixed  ...$args The arguments.
			 * @return mixed
			 */
			public function call(string $method, mixed ...$args): mixed {
				return $this->$method(...$args);
			}
		};
	}//end host()

	/**
	 * An admin is always the beheerder, whatever the groups say.
	 *
	 * @return void
	 */
	public function testAnAdminIsABeheerder(): void {
		$this->assertSame('beheerder', $this->host([], ['root'])->call('resolveActorRole', 'root'));
	}//end testAnAdminIsABeheerder()

	/**
	 * Without a session user a non-admin has no role.
	 *
	 * @return void
	 */
	public function testNoSessionUserHasNoRole(): void {
		$this->assertNull($this->host([], [], ['default-a'], false)->call('resolveActorRole', 'jan'));
	}//end testNoSessionUserHasNoRole()

	/**
	 * A member of a default group gets that group as role when nothing is configured.
	 *
	 * @return void
	 */
	public function testAMemberOfADefaultGroupGetsThatRole(): void {
		$host = $this->host([], [], ['default-b']);

		$this->assertSame('default-b', $host->call('resolveActorRole', 'jan'));
	}//end testAMemberOfADefaultGroupGetsThatRole()

	/**
	 * A user in none of the allowed groups has no role.
	 *
	 * @return void
	 */
	public function testAUserInNoAllowedGroupHasNoRole(): void {
		$this->assertNull($this->host([], [], ['other'])->call('resolveActorRole', 'jan'));
	}//end testAUserInNoAllowedGroupHasNoRole()

	/**
	 * The configured groups replace the defaults, trimmed and without blanks.
	 *
	 * @return void
	 */
	public function testConfiguredGroupsReplaceTheDefaults(): void {
		$host = $this->host(['brp.allowed_groups' => ' g1, ,g2 '], [], ['g2', 'default-a']);

		$this->assertSame(['g1', 'g2'], array_values($host->call('allowedLookupGroups')));
		$this->assertSame('g2', $host->call('resolveActorRole', 'jan'));
	}//end testConfiguredGroupsReplaceTheDefaults()

	/**
	 * A group that does not exist is skipped and the next one is tried.
	 *
	 * @return void
	 */
	public function testAMissingGroupIsSkipped(): void {
		$host = $this->host([], [], ['g2']);

		$user = $host->userSession->getUser();

		$this->assertSame('g2', $host->call('firstMemberGroup', $user, ['missing', 'g2']));
	}//end testAMissingGroupIsSkipped()

	/**
	 * Without a register and schema in the config nothing is saved and the request comes back.
	 *
	 * @return void
	 */
	public function testNothingIsSavedWithoutRegisterAndSchema(): void {
		$host = $this->host(['register' => 'r1']);

		$this->assertSame(['a' => 1], $host->call('saveLookupRequest', ['a' => 1]));
		$this->assertSame(['p' => 1], $host->call('saveBrpPerson', ['p' => 1]));
		$this->assertSame([], $host->saved);
	}//end testNothingIsSavedWithoutRegisterAndSchema()

	/**
	 * A saved lookup request comes back as the object service answered it.
	 *
	 * @return void
	 */
	public function testALookupRequestIsSaved(): void {
		$host = $this->host(['register' => 'r1', 'brpLookupVerzoek_schema' => 's1'], [], [], true, ['id' => 'saved-1']);

		$this->assertSame(['id' => 'saved-1'], $host->call('saveLookupRequest', ['a' => 1]));
		$this->assertSame(['a' => 1], $host->saved[0]['object']);
	}//end testALookupRequestIsSaved()

	/**
	 * A person with an id is saved under that id, one without is saved as new.
	 *
	 * @return void
	 */
	public function testAPersonIsSavedUnderItsOwnId(): void {
		$config = ['register' => 'r1', 'brpPersoon_schema' => 's2'];
		$host = $this->host($config, [], [], true, ['ok' => true]);

		$host->call('saveBrpPerson', ['@self' => ['id' => 'u-1'], 'name' => 'Jan']);
		$host->call('saveBrpPerson', ['name' => 'Piet']);

		$this->assertSame('u-1', $host->saved[0]['uuid']);
		$this->assertNull($host->saved[1]['uuid']);
	}//end testAPersonIsSavedUnderItsOwnId()

	/**
	 * A failing save is logged and the payload comes back.
	 *
	 * @return void
	 */
	public function testAFailingSaveReturnsThePayload(): void {
		$host = $this->host(
			['register' => 'r1', 'brpLookupVerzoek_schema' => 's1', 'brpPersoon_schema' => 's2'],
			[],
			[],
			true,
			new \RuntimeException('down')
		);

		$this->assertSame(['a' => 1], $host->call('saveLookupRequest', ['a' => 1]));
		$this->assertSame(['p' => 1], $host->call('saveBrpPerson', ['p' => 1]));
		$this->assertSame(['lookupVerzoek save failed', 'brpPersoon save failed'], $host->errors);
	}//end testAFailingSaveReturnsThePayload()

	/**
	 * An object answers as array, a serialisable object as its array, anything else as the fallback.
	 *
	 * @return void
	 */
	public function testSavedOrFallbackShapes(): void {
		$host = $this->host();
		$serialisable = new class() {
			public function jsonSerialize(): array {
				return ['x' => 1];
			}
		};

		$this->assertSame(['a' => 1], $host->call('savedOrFallback', ['a' => 1], ['f' => 1]));
		$this->assertSame(['x' => 1], $host->call('savedOrFallback', $serialisable, ['f' => 1]));
		$this->assertSame(['f' => 1], $host->call('savedOrFallback', new \stdClass(), ['f' => 1]));
	}//end testSavedOrFallbackShapes()
}//end class
