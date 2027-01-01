<?php

/**
 * Test stub for OCA\OpenRegister\Search\Service\Reporting\ReportParameters.
 *
 * Binds run-time parameter values into a template's filters the way
 * OpenRegister's report engine does: every `{"$param": "<name>"}` marker is
 * replaced by the supplied value, and a missing required value is refused.
 * Type checks are left to the real class. A no-op when the real openregister
 * app is present (class_exists guard).
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Stubs\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

if (class_exists(ReportParameters::class) === false) {
	/**
	 * Stub ReportParameters, used only in standalone unit tests.
	 */
	class ReportParameters {
		public const MARKER = '$param';

		/**
		 * Bind the supplied values into the template's filters.
		 *
		 * @param array<string, mixed> $template The template.
		 * @param array<string, mixed> $values   The supplied values by parameter name.
		 *
		 * @return array<string, mixed> The template with every marker replaced.
		 *
		 * @throws InvalidArgumentException When a required value is missing or a marker names no supplied value.
		 */
		public function bind(array $template, array $values): array {
			foreach (($template['parameters'] ?? []) as $parameter) {
				$name = (string)($parameter['name'] ?? '');
				if (($parameter['required'] ?? false) === true && array_key_exists($name, $values) === false) {
					throw new InvalidArgumentException('The report parameter ' . $name . ' is required');
				}
			}

			return $this->replace(node: $template, values: $values);
		}//end bind()

		/**
		 * Replace every marker below a node.
		 *
		 * @param mixed                $node   The node.
		 * @param array<string, mixed> $values The supplied values.
		 *
		 * @return mixed The node with its markers replaced.
		 */
		private function replace(mixed $node, array $values): mixed {
			if (is_array($node) === false) {
				return $node;
			}

			if (count($node) === 1 && array_key_exists(self::MARKER, $node) === true) {
				$name = (string)$node[self::MARKER];
				if (array_key_exists($name, $values) === false) {
					throw new InvalidArgumentException('No value for the report parameter ' . $name);
				}

				return $values[$name];
			}

			foreach ($node as $key => $child) {
				$node[$key] = $this->replace(node: $child, values: $values);
			}

			return $node;
		}//end replace()
	}//end class
}//end if
