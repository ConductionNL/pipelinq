<?php

/**
 * Pipelinq EngineReportFigures.
 *
 * Reads the installed report template of a pipelinq report, renders it to json through
 * OpenRegister's report engine and gives the figures of a rendered total section. The
 * contract and appointment figures readers share it.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/contract-figures-report-engine/specs/contract-renewal-tracking/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\Pipelinq\Util\CastingPayloadToArray;
use RuntimeException;

/**
 * Template lookup, json render and total-section figures of one report.
 *
 * @spec openspec/changes/contract-figures-report-engine/specs/contract-renewal-tracking/spec.md
 */
class EngineReportFigures {
	use CastingPayloadToArray;

	private const TEMPLATES = 'report-templates';

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface  $objectService Reads the installed template.
	 * @param ReportTemplateGenerator $generator     The report engine.
	 * @param string                  $slug          The slug of the template.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly ReportTemplateGenerator $generator,
		private readonly string $slug,
	) {
	}//end __construct()

	/**
	 * The installed template, with nothing bound into it.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When it is not installed.
	 *
	 * @spec openspec/changes/contract-figures-report-engine/specs/contract-renewal-tracking/spec.md
	 */
	public function template(): array {
		$target = new RegisterSchemaSlugs(register: self::TEMPLATES, schema: self::TEMPLATES);
		$found  = (array) $this->objectService->searchObjectsBySlug(target: $target, filters: ['slug' => $this->slug]);
		$found  = array_map(fn (mixed $object): array => $this->toArray(object: $object), $found);
		$mine   = array_values(array_filter($found, fn (array $template): bool => ($template['slug'] ?? null) === $this->slug));

		return ($mine[0] ?? throw new RuntimeException('The report template ' . $this->slug . ' is not installed'));
	}//end template()

	/**
	 * The template rendered to json over a period, its sections by key.
	 *
	 * @param array<string, mixed> $template The template, bound or not.
	 * @param ReportPeriod         $period   The window.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/changes/contract-figures-report-engine/specs/contract-renewal-tracking/spec.md
	 */
	public function sections(array $template, ReportPeriod $period): array {
		$rendered = $this->generator->generate(template: $template, period: $period, format: 'json');
		$document = (array) json_decode((string) $rendered['bytes'], true, 512, JSON_THROW_ON_ERROR);
		$names    = array_column(array_values((array) $template['sections']), 'key');
		$byKey    = [];
		foreach (array_values((array) ($document['sections'] ?? [])) as $position => $section) {
			$byKey[(string) ($names[$position] ?? '')] = (array) $section;
		}

		return $byKey;
	}//end sections()

	/**
	 * One rendered section by its key.
	 *
	 * @param array<string, array<string, mixed>> $sections The rendered sections by key.
	 * @param string                              $key      The section key.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the render lacks it.
	 *
	 * @spec openspec/changes/contract-figures-report-engine/specs/contract-renewal-tracking/spec.md
	 */
	public function section(array $sections, string $key): array {
		return ($sections[$key] ?? throw new RuntimeException('The report render of ' . $this->slug . ' lacks the section ' . $key));
	}//end section()

	/**
	 * The figures of a total section, read from the last cells of its one table row.
	 *
	 * @param array<string, mixed> $section The rendered section.
	 * @param list<string>         $names   The figures, in the template's metric order.
	 *
	 * @return array<string, int|float>
	 *
	 * @spec openspec/changes/contract-figures-report-engine/specs/contract-renewal-tracking/spec.md
	 */
	public function row(array $section, array $names): array {
		$cells = array_slice(array_values((array) ($section['table']['rows'][0] ?? [])), -count($names));
		$cells = array_pad($cells, count($names), 0);

		return array_combine($names, array_map([self::class, 'number'], $cells));
	}//end row()

	/**
	 * A rendered cell as a number, zero when it is not numeric.
	 *
	 * @param mixed $cell The cell.
	 *
	 * @return int|float
	 *
	 * @spec openspec/changes/contract-figures-report-engine/specs/contract-renewal-tracking/spec.md
	 */
	public static function number(mixed $cell): int|float {
		if (is_numeric($cell) === false) {
			return 0;
		}

		if (is_int($cell) === true) {
			return $cell;
		}

		return (float) $cell;
	}//end number()
}//end class
