<?php

/**
 * Unit tests for IdentityKind.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Repair
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/unify-client-contact/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Repair;

use OCA\Pipelinq\Repair\IdentityKind;
use PHPUnit\Framework\TestCase;

/**
 * The two identity kinds a repair step walks.
 */
class IdentityKindTest extends TestCase {

	/**
	 * The client kind is an account entity that stores client objects.
	 *
	 * @return void
	 */
	public function testTheClientKindIsAnAccountOfTypeClient(): void {
		$kind = IdentityKind::client();

		$this->assertSame(expected: 'account', actual: $kind->entityType);
		$this->assertSame(expected: 'client', actual: $kind->objectType);
		$this->assertTrue(condition: $kind->isClient());
	}//end testTheClientKindIsAnAccountOfTypeClient()

	/**
	 * The contact kind is a contact entity that stores contact objects and is not a client.
	 *
	 * @return void
	 */
	public function testTheContactKindIsNotAClient(): void {
		$kind = IdentityKind::contact();

		$this->assertSame(expected: 'contact', actual: $kind->entityType);
		$this->assertSame(expected: 'contact', actual: $kind->objectType);
		$this->assertFalse(condition: $kind->isClient());
	}//end testTheContactKindIsNotAClient()
}//end class
