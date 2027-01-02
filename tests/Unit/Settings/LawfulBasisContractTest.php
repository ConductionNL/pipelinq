<?php

/**
 * The GDPR lawful-basis enums still offer `contract` after the contract slug rename.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * `contract` became `salesContract` as a schema slug, but it is also a GDPR
 * Article 6 lawful basis; rewriting that value would change the legal ground a
 * consent record claims.
 */
final class LawfulBasisContractTest extends TestCase {

	/**
	 * Collect every lawfulBasis / legalBasis enum in the shipped register fragments.
	 *
	 * @param mixed                             $node  Decoded JSON node.
	 * @param string                            $where Where the node sits, for messages.
	 * @param array<string, array<int, string>> $found Enums found, by location.
	 *
	 * @return void
	 */
	private function collect(mixed $node, string $where, array &$found): void {
		if (is_array($node) === false) {
			return;
		}

		foreach ($node as $key => $value) {
			if (in_array($key, ['lawfulBasis', 'legalBasis'], true) === true && isset($value['enum']) === true) {
				$found[$where . '/' . $key] = $value['enum'];
			}

			$this->collect($value, $where . '/' . (string)$key, $found);
		}

	}//end collect()

	/**
	 * Every lawfulBasis and legalBasis enum in the fragments still offers `contract`.
	 *
	 * @return void
	 */
	public function testEveryLawfulBasisEnumStillOffersContract(): void {
		$found = [];
		$files = glob(__DIR__ . '/../../../lib/Settings/register.d/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$this->collect(json_decode((string)file_get_contents($file), true), basename($file), $found);
		}

		// Positive control: the scan reaches the three consent schemas the spec names.
		$this->assertGreaterThanOrEqual(3, count($found));
		foreach ($found as $where => $enum) {
			$this->assertContains('contract', $enum, $where . ' must still offer the contract lawful basis');
			$this->assertNotContains('salesContract', $enum, $where . ' must not carry the renamed slug');
		}

	}//end testEveryLawfulBasisEnumStillOffersContract()
}//end class
