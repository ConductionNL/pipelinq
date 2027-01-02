<?php

/**
 * Test stub for OCA\OpenRegister\Search\Service\Reporting\ReportParameters.
 *
 * Binds run-time parameter values into a template's filters the way
 * OpenRegister's report engine does: every `{"$param": "<name>"}` marker is
 * replaced by the supplied value, every `$param.<name>` in an expression by
 * the value or its default, and a missing required value is refused.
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

			$complete = $this->withDefaults(template: $template, values: $values);
			$bound = $this->replace(node: $template, values: $complete);

			return $this->expressions(node: $bound, values: $complete);
		}//end bind()

		/**
		 * The supplied values, completed with each declared default.
		 *
		 * @param array<string, mixed> $template The template.
		 * @param array<string, mixed> $values   The supplied values.
		 *
		 * @return array<string, mixed> The values with defaults.
		 */
		private function withDefaults(array $template, array $values): array {
			foreach (($template['parameters'] ?? []) as $parameter) {
				$name = (string)($parameter['name'] ?? '');
				if (array_key_exists($name, $values) === false && array_key_exists('default', (array)$parameter) === true) {
					$values[$name] = $parameter['default'];
				}
			}

			return $values;
		}//end withDefaults()

		/**
		 * Write every `$param.<name>` in an `expression` as the bound number, as the engine does
		 * (ConductionNL/openregister#22703).
		 *
		 * @param mixed                $node   The node.
		 * @param array<string, mixed> $values The values with defaults.
		 *
		 * @return mixed The node with its expressions bound.
		 */
		private function expressions(mixed $node, array $values): mixed {
			if (is_array($node) === false) {
				return $node;
			}

			foreach ($node as $key => $value) {
				if ($key === 'expression' && is_string($value) === true) {
					$node[$key] = (string)preg_replace_callback(
						'/\$param\.([A-Za-z_][A-Za-z0-9_]*)/',
						static function (array $match) use ($values): string {
							if (array_key_exists($match[1], $values) === false) {
								throw new InvalidArgumentException('Parameter `' . $match[1] . '` is used in an expression but has no value or default.');
							}

							return rtrim(rtrim(sprintf('%.12F', (float)$values[$match[1]]), '0'), '.');
						},
						$value
					);
					continue;
				}

				$node[$key] = $this->expressions(node: $value, values: $values);
			}

			return $node;
		}//end expressions()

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
