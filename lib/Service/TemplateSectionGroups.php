<?php

/**
 * Pipelinq TemplateSectionGroups.
 *
 * Finds a rendered report section by the key it carries in its template.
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
 * The groups of a rendered section: the engine's json keeps the template's section order.
 *
 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
 */
trait TemplateSectionGroups {
	/**
	 * The groups of one rendered section, found by its key in the template.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param array<string, mixed> $document The json render.
	 * @param string               $key      The section key.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws RuntimeException When the template lacks the section.
	 */
	private function sectionGroups(array $template, array $document, string $key): array {
		foreach (array_values((array)($template['sections'] ?? [])) as $position => $section) {
			if (($section['key'] ?? null) === $key) {
				return array_values((array)($document['sections'][$position]['groups'] ?? []));
			}
		}

		throw new RuntimeException('The report template ' . (string)($template['slug'] ?? '') . ' lacks the sections ' . $key);
	}//end sectionGroups()
}//end trait
