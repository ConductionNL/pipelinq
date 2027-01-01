<?php

/**
 * Pipelinq RenderedReport.
 *
 * A report template rendered to json for a period, read by section key.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use RuntimeException;

/**
 * The engine's json for a template and a period. It keeps the template's section order, so a
 * section is found by the key the template gives it.
 *
 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
 */
final class RenderedReport {
	/**
	 * A rendered report.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param array<string, mixed> $document The json render.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	public function __construct(
		private readonly array $template,
		private readonly array $document,
	) {
	}//end __construct()

	/**
	 * The template that was rendered.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	public function template(): array {
		return $this->template;
	}//end template()

	/**
	 * The groups of one section.
	 *
	 * @param string $key The section key.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws RuntimeException When the template lacks the section.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	public function groups(string $key): array {
		return array_values((array)($this->document['sections'][$this->position(key: $key)]['groups'] ?? []));
	}//end groups()

	/**
	 * The value of each group of one section, by the group's key.
	 *
	 * @param string $key The section key.
	 *
	 * @return array<string, float>
	 *
	 * @throws RuntimeException When the template lacks the section.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	public function values(string $key): array {
		$values = [];
		foreach ($this->groups(key: $key) as $group) {
			$values[(string)($group['key'] ?? '')] = (float)($group['value'] ?? 0);
		}

		return $values;
	}//end values()

	/**
	 * The rows of one section's table.
	 *
	 * @param string $key The section key.
	 *
	 * @return array<int, mixed>
	 *
	 * @throws RuntimeException When the template lacks the section.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	public function rows(string $key): array {
		return array_values((array)($this->document['sections'][$this->position(key: $key)]['table']['rows'] ?? []));
	}//end rows()

	/**
	 * The one section of the document that a key names, with the sections the template declares.
	 *
	 * @param array<int, string> $keys The section keys that must all exist.
	 *
	 * @return array<string, array<string, mixed>> The rendered section by key.
	 *
	 * @throws RuntimeException When a key is missing from the template.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	public function sections(array $keys): array {
		$found = [];
		foreach ($keys as $key) {
			$found[$key] = (array)($this->document['sections'][$this->position(key: $key)] ?? []);
		}

		return $found;
	}//end sections()

	/**
	 * Where a section sits in the template, and so in the document.
	 *
	 * @param string $key The section key.
	 *
	 * @return int
	 *
	 * @throws RuntimeException When the template lacks the section.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private function position(string $key): int {
		foreach (array_values((array)($this->template['sections'] ?? [])) as $position => $section) {
			if (($section['key'] ?? null) === $key) {
				return $position;
			}
		}

		throw new RuntimeException('The report template ' . (string)($this->template['slug'] ?? '') . ' lacks the sections ' . $key);
	}//end position()
}//end class
