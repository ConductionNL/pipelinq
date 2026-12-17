<?php

/**
 * Behavioural tests for RegisterOptions: find and save options and deletions target the given register and schema.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Util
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

namespace OCA\Pipelinq\Tests\Unit\Util;

use OCA\Pipelinq\Util\RegisterOptions;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

/**
 * Tests for RegisterOptions.
 */
class RegisterOptionsTest extends TestCase {

	/**
	 * Save options target the register and the asked schema, with no uuid.
	 *
	 * @return void
	 */
	public function testSaveOptionsTargetTheRegisterAndSchema(): void {
		$options = (new RegisterOptions(register: 'crm'))->saveOptions(schema: 'call');

		self::assertSame(expected: 'crm', actual: $options->target->register);
		self::assertSame(expected: 'call', actual: $options->target->schema);
		self::assertNull(actual: $options->uuid);
	}//end testSaveOptionsTargetTheRegisterAndSchema()

	/**
	 * A deletion names the object in the register and schema and is soft.
	 *
	 * @return void
	 */
	public function testDeletionIsSoft(): void {
		$deletion = (new RegisterOptions(register: 'crm'))->deletion(uuid: 'c-1', schema: 'consent');

		self::assertSame(expected: 'c-1', actual: $deletion->uuid);
		self::assertSame(expected: 'crm', actual: $deletion->target->register);
		self::assertSame(expected: 'consent', actual: $deletion->target->schema);
		self::assertFalse(condition: $deletion->permanent);
	}//end testDeletionIsSoft()

	/**
	 * A permanent deletion is the same deletion with the permanent flag set.
	 *
	 * @return void
	 */
	public function testPermanentDeletionIsPermanent(): void {
		$deletion = (new RegisterOptions(register: 'crm'))->permanentDeletion(uuid: 'm-1', schema: 'callMirror');

		self::assertSame(expected: 'm-1', actual: $deletion->uuid);
		self::assertSame(expected: 'crm', actual: $deletion->target->register);
		self::assertSame(expected: 'callMirror', actual: $deletion->target->schema);
		self::assertTrue(condition: $deletion->permanent);
	}//end testPermanentDeletionIsPermanent()

	/**
	 * A silent update names the object, skips audit and events, and acts as the given user.
	 *
	 * @return void
	 */
	public function testSilentUpdateActsAsTheGivenUserWithoutAudit(): void {
		$admin   = $this->createMock(IUser::class);
		$options = (new RegisterOptions(register: 'crm'))->silentUpdate(schema: 'crmTask', uuid: 't-1', actor: $admin);

		self::assertSame(expected: 'crm', actual: $options->target->register);
		self::assertSame(expected: 'crmTask', actual: $options->target->schema);
		self::assertSame(expected: 't-1', actual: $options->uuid);
		self::assertTrue(condition: $options->policy->silent);
		self::assertSame(expected: $admin, actual: $options->actor->currentUser);
	}//end testSilentUpdateActsAsTheGivenUserWithoutAudit()

	/**
	 * Find options and an update's save options target the register and schema.
	 *
	 * @return void
	 */
	public function testFindOptionsAndAnUpdateTargetTheRegisterAndSchema(): void {
		$options = new RegisterOptions(register: 'crm');

		self::assertSame(expected: 'crm', actual: $options->findOptions(schema: 'label')->register);
		self::assertSame(expected: 'label', actual: $options->findOptions(schema: 'label')->schema);
		self::assertSame(expected: 'l-1', actual: $options->saveOptions(schema: 'label', uuid: 'l-1')->uuid);
	}//end testFindOptionsAndAnUpdateTargetTheRegisterAndSchema()
}//end class
