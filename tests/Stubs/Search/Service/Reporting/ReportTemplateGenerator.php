<?php

/**
 * Test stub for OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator.
 *
 * A minimal class declaration so unit tests in a bare environment (no
 * openregister installed) can type-hint against OpenRegister's report engine.
 * Tests extend it with a fake that renders a template over an in-memory fixture.
 * A no-op when the real openregister app is present (class_exists guard).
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

if (class_exists(ReportTemplateGenerator::class) === false) {
	/**
	 * Stub ReportTemplateGenerator, used only in standalone unit tests.
	 */
	class ReportTemplateGenerator {
		/**
		 * Generate a report from a template over a period.
		 *
		 * @param array<string, mixed> $template The template object's data.
		 * @param ReportPeriod $period The period.
		 * @param string $format The format.
		 *
		 * @return array{mime: string, filename: string, bytes: string}
		 */
		public function generate(array $template, ReportPeriod $period, string $format): array {
			return ['mime' => 'application/json', 'filename' => 'report.json', 'bytes' => '{"sections":[]}'];
		}//end generate()
	}//end class
}//end if
