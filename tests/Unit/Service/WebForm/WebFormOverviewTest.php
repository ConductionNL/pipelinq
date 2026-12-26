<?php

/**
 * Unit tests for WebFormOverview.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\WebForm
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\WebForm;

use OCA\Pipelinq\Kernel\Contracts\WebFormBindingCheckInterface;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\WebForm\WebFormFinder;
use OCA\Pipelinq\Service\WebForm\WebFormOverview;
use OCA\Pipelinq\Service\WebForm\WebFormSubmissionCount;
use OCA\Pipelinq\Tests\Unit\Service\WebForm\Fakes\FakeObjectStore;
use OCA\Pipelinq\Tests\Unit\Service\WebForm\Fakes\ObjectServiceContract;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

use PHPUnit\Framework\Attributes\UsesClass;
/**
 * The Intake forms list reads, per published form, its submits this month and whether it needs a check.
 *
 * @spec openspec/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check
 */
#[CoversClass(WebFormOverview::class)]
#[UsesClass(\OCA\Pipelinq\Service\WebForm\WebFormFinder::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class WebFormOverviewTest extends TestCase {

	use ObjectServiceContract;

	/**
	 * The board's three forms: two published Nextcloud Forms bindings and a draft public form.
	 *
	 * @return array<int, array<string, mixed>> The stored rows.
	 */
	private static function boardForms(): array {
		return [
			[
				'@self' => ['id' => 'f-melding'],
				'title' => 'Melding openbare ruimte',
				'key' => 'melding-openbare-ruimte',
				'status' => 'published',
				'formsFormId' => 5,
			],
			['@self' => ['id' => 'f-afspraak'], 'title' => 'Afspraak balie', 'key' => 'afspraak-balie', 'status' => 'published', 'formsFormId' => 6],
			['@self' => ['id' => 'f-contact'], 'title' => 'Contactformulier website', 'key' => 'contact', 'status' => 'draft'],
		];
	}//end boardForms()

	/**
	 * The overview over the board's forms.
	 *
	 * @param WebFormBindingCheckInterface $check The check.
	 *
	 * @return WebFormOverview The overview.
	 */
	private function overview(WebFormBindingCheckInterface $check): WebFormOverview {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ['register' => '20', 'webForm_schema' => '40'][$key] ?? $default
		);
		$counts = $this->createMock(originalClassName: WebFormSubmissionCount::class);
		$counts->method('thisMonth')->willReturnMap([['f-melding', 41], ['f-afspraak', 126]]);

		return new WebFormOverview(
			finder: new WebFormFinder(appConfig: $config, objectService: $this->contractOver(store: new FakeObjectStore(rows: ['40' => self::boardForms()])), registerResolver: new RegisterResolverService(appConfig: $config)),
			check: $check,
			counts: $counts,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end overview()

	/**
	 * The board's list: "Melding openbare ruimte" 41 this month and needs a check (its Kenteken question is gone),
	 * "Afspraak balie" 126 this month; the draft is not in the overview.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check
	 */
	public function testEachPublishedFormHasItsCountAndCheck(): void {
		$unknown = ['property' => 'kenteken', 'code' => 'question-unknown', 'message' => 'The question "Kenteken" is no longer on the form.'];
		$check = $this->createMock(originalClassName: WebFormBindingCheckInterface::class);
		$check->expects($this->exactly(count: 2))->method('findings')->willReturnCallback(
			static function (array $form) use ($unknown): array {
				if (($form['id'] ?? '') === 'f-melding') {
					return [$unknown];
				}

				return [];
			}
		);

		$this->assertSame(
			expected: [
				'f-melding' => ['submissionsThisMonth' => 41, 'needsCheck' => true, 'findings' => [$unknown]],
				'f-afspraak' => ['submissionsThisMonth' => 126, 'needsCheck' => false, 'findings' => []],
			],
			actual: $this->overview(check: $check)->forms()
		);
	}//end testEachPublishedFormHasItsCountAndCheck()

	/**
	 * A check that cannot run reads as needing one, and the other forms still answer.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check
	 */
	public function testACheckThatCannotRunNeedsOne(): void {
		$check = $this->createMock(originalClassName: WebFormBindingCheckInterface::class);
		$check->method('findings')->willReturnCallback(
			static function (array $form): array {
				if (($form['id'] ?? '') === 'f-melding') {
					throw new RuntimeException('Forms is down');
				}

				return [];
			}
		);

		$forms = $this->overview(check: $check)->forms();

		$this->assertTrue(condition: $forms['f-melding']['needsCheck']);
		$this->assertSame(expected: 'check-failed', actual: $forms['f-melding']['findings'][0]['code']);
		$this->assertFalse(condition: $forms['f-afspraak']['needsCheck']);
	}//end testACheckThatCannotRunNeedsOne()

	/**
	 * A form without an id cannot be listed, counted or checked, and is skipped.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check
	 */
	public function testAFormWithoutAnIdIsSkipped(): void {
		$finder = $this->createMock(originalClassName: WebFormFinder::class);
		$finder->method('allPublished')->willReturn([['title' => 'Zonder id'], ['id' => 'f-1', 'title' => 'Met id']]);
		$check = $this->createMock(originalClassName: WebFormBindingCheckInterface::class);
		$check->expects($this->once())->method('findings')->willReturn([]);
		$counts = $this->createMock(originalClassName: WebFormSubmissionCount::class);
		$counts->expects($this->once())->method('thisMonth')->with('f-1')->willReturn(3);

		$overview = new WebFormOverview(
			finder: $finder,
			check: $check,
			counts: $counts,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);

		$this->assertSame(
			expected: ['f-1' => ['submissionsThisMonth' => 3, 'needsCheck' => false, 'findings' => []]],
			actual: $overview->forms()
		);
	}//end testAFormWithoutAnIdIsSkipped()
}//end class
