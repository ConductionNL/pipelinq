<?php

/**
 * Tests for StaffProfileFields.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/screens-inloop-resource-board/specs/appointment-booking/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\StaffProfileFields;
use OCP\Accounts\IAccount;
use OCP\Accounts\IAccountManager;
use OCP\Accounts\IAccountProperty;
use OCP\Accounts\PropertyDoesNotExistException;
use OCP\IUser;
use OCP\Profile\IProfileManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Function and department read as the profile shows them to the visitor; a
 * private, missing or hidden field reads as an empty string.
 */
#[CoversClass(\OCA\Pipelinq\Service\StaffProfileFields::class)]
class StaffProfileFieldsTest extends TestCase {

	/**
	 * The fields service over a profile with these properties and these fields hidden from the visitor.
	 *
	 * @param array<string, IAccountProperty> $properties Properties by name; a name left out does not exist.
	 * @param array<int, string>              $hidden     Field names the visitor may not see.
	 *
	 * @return StaffProfileFields The service.
	 */
	private function fields(array $properties, array $hidden=[]): StaffProfileFields {
		$account = $this->createMock(originalClassName: IAccount::class);
		$account->method('getProperty')->willReturnCallback(
			function (string $name) use ($properties) {
				if (isset($properties[$name]) === false) {
					throw new PropertyDoesNotExistException($name);
				}

				return $properties[$name];
			}
		);
		$accounts = $this->createMock(originalClassName: IAccountManager::class);
		$accounts->method('getAccount')->willReturn($account);
		$profiles = $this->createMock(originalClassName: IProfileManager::class);
		$profiles->method('isProfileFieldVisible')->willReturnCallback(
			fn (string $field): bool => in_array(needle: $field, haystack: $hidden, strict: true) === false
		);

		return new StaffProfileFields(accountManager: $accounts, profileManager: $profiles);
	}//end fields()

	/**
	 * A property with a value and a scope.
	 *
	 * @param string $value The value.
	 * @param string $scope The scope.
	 *
	 * @return IAccountProperty The property.
	 */
	private function property(string $value, string $scope): IAccountProperty {
		$property = $this->createMock(originalClassName: IAccountProperty::class);
		$property->method('getValue')->willReturn($value);
		$property->method('getScope')->willReturn($scope);

		return $property;
	}//end property()

	/**
	 * Both fields read as their trimmed value when the profile shows them.
	 *
	 * @return void
	 */
	public function testVisibleFieldsReadAsTheirTrimmedValue(): void {
		$fields = $this->fields(
			properties: [
				IAccountManager::PROPERTY_HEADLINE     => $this->property(value: ' Woo-adviseur ', scope: IAccountManager::SCOPE_LOCAL),
				IAccountManager::PROPERTY_ORGANISATION => $this->property(value: 'Woo en informatie', scope: IAccountManager::SCOPE_PUBLISHED),
			]
		);

		$this->assertSame(
			['function' => 'Woo-adviseur', 'department' => 'Woo en informatie'],
			$fields->visibleTo(target: $this->createMock(originalClassName: IUser::class), visitor: $this->createMock(originalClassName: IUser::class))
		);
	}//end testVisibleFieldsReadAsTheirTrimmedValue()

	/**
	 * A private property, a missing property and a field hidden from the visitor all read as empty.
	 *
	 * @return void
	 */
	public function testPrivateMissingAndHiddenFieldsReadAsEmpty(): void {
		$private = $this->fields(
			properties: [IAccountManager::PROPERTY_HEADLINE => $this->property(value: 'Secret', scope: IAccountManager::SCOPE_PRIVATE)]
		);
		$user    = $this->createMock(originalClassName: IUser::class);
		$this->assertSame(['function' => '', 'department' => ''], $private->visibleTo(target: $user, visitor: $user));

		$hidden = $this->fields(
			properties: [IAccountManager::PROPERTY_ORGANISATION => $this->property(value: 'Woo', scope: IAccountManager::SCOPE_LOCAL)],
			hidden: [IAccountManager::PROPERTY_ORGANISATION]
		);
		$this->assertSame(['function' => '', 'department' => ''], $hidden->visibleTo(target: $user, visitor: $user));
	}//end testPrivateMissingAndHiddenFieldsReadAsEmpty()
}//end class
