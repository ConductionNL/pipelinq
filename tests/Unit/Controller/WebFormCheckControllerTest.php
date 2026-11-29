<?php

/**
 * Unit tests for WebFormCheckController.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-a-public-pipelinq-form-names-its-destination-and-is-checked-when-published
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\WebFormCheckController;
use OCA\Pipelinq\Kernel\Contracts\WebFormBindingCheckInterface;
use OCA\Pipelinq\Service\WebForm\WebFormBindingOptions;
use OCA\Pipelinq\Service\WebForm\WebFormOverview;
use OCP\AppFramework\Http;
use OCA\Pipelinq\Settings\AdminSettings;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;

/**
 * The admin screen checks a website form as publishing would, without saving it.
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-a-public-pipelinq-form-names-its-destination-and-is-checked-when-published
 */
#[CoversClass(WebFormCheckController::class)]
class WebFormCheckControllerTest extends TestCase {

	/**
	 * The controller over a request carrying `form`.
	 *
	 * @param mixed                        $form     The `form` parameter.
	 * @param WebFormBindingCheckInterface $check    The check.
	 * @param WebFormOverview|null         $overview The list's overview, a stub when null.
	 * @param WebFormBindingOptions|null   $options  The binding screen's options, a stub when null.
	 * @param array<int, array<int, mixed>> $params   More request parameters, as getParam's value map.
	 *
	 * @return WebFormCheckController The controller.
	 */
	private function controller(
		mixed $form,
		WebFormBindingCheckInterface $check,
		?WebFormOverview $overview = null,
		?WebFormBindingOptions $options = null,
		array $params = []
	): WebFormCheckController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnMap(array_merge([['form', null, $form]], $params));

		return new WebFormCheckController(
			request: $request,
			check: $check,
			overview: ($overview ?? $this->createMock(originalClassName: WebFormOverview::class)),
			options: ($options ?? $this->createMock(originalClassName: WebFormBindingOptions::class))
		);
	}//end controller()

	/**
	 * A draft is checked as published, and its findings come back: the board's "Titel is niet gekoppeld" and key in use.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/website-forms-submit-into-tickets/tasks.md#task-3.5
	 */
	public function testADraftIsCheckedAsIfPublished(): void {
		$findings = [
			['property' => 'key', 'code' => 'key-taken', 'message' => 'Another published form already uses the key "contact".'],
			['property' => 'title', 'code' => 'required-unmapped', 'message' => 'Title is not linked.'],
		];
		$destination = ['register' => 'pipelinq', 'schema' => 'ticket'];
		$form = ['id' => 'f1', 'title' => 'Contactformulier website', 'key' => 'contact', 'status' => 'draft', 'destination' => $destination];
		$check = $this->createMock(originalClassName: WebFormBindingCheckInterface::class);
		$check->expects($this->once())->method('findings')
			->with(['status' => 'published', 'id' => 'f1', 'title' => 'Contactformulier website', 'key' => 'contact', 'destination' => $destination])
			->willReturn($findings);

		$response = $this->controller(form: $form, check: $check)->check();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['publishable' => false, 'findings' => $findings], actual: $response->getData());
	}//end testADraftIsCheckedAsIfPublished()

	/**
	 * A form without findings may be published.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/website-forms-submit-into-tickets/tasks.md#task-3.5
	 */
	public function testAFormWithoutFindingsIsPublishable(): void {
		$check = $this->createMock(originalClassName: WebFormBindingCheckInterface::class);
		$check->method('findings')->willReturn([]);

		$response = $this->controller(form: ['key' => 'contact'], check: $check)->check();

		$this->assertSame(expected: ['publishable' => true, 'findings' => []], actual: $response->getData());
	}//end testAFormWithoutFindingsIsPublishable()

	/**
	 * Anything but an object in `form` is refused and nothing is checked.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/website-forms-submit-into-tickets/tasks.md#task-3.5
	 */
	public function testAMissingOrListFormIsRefused(): void {
		$check = $this->createMock(originalClassName: WebFormBindingCheckInterface::class);
		$check->expects($this->never())->method('findings');

		foreach ([null, 'contact', [], ['a', 'b']] as $form) {
			$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $this->controller(form: $form, check: $check)->check()->getStatus());
		}
	}//end testAMissingOrListFormIsRefused()

	/**
	 * The check is for admins and those delegated pipelinq's admin settings: neither public nor open to every user.
	 *
	 * @return void
	 */
	public function testTheRouteIsForAdmins(): void {
		foreach (['check', 'overview', 'bindingOptions'] as $name) {
			$method = new ReflectionMethod(WebFormCheckController::class, $name);
			$this->assertSame(expected: [], actual: $method->getAttributes(NoAdminRequired::class));
			$this->assertSame(expected: [], actual: $method->getAttributes(PublicPage::class));
			$delegated = $method->getAttributes(AuthorizedAdminSetting::class);
			$this->assertCount(expectedCount: 1, haystack: $delegated);
			$this->assertSame(expected: ['settings' => AdminSettings::class], actual: $delegated[0]->getArguments());
		}
	}//end testTheRouteIsForAdmins()

	/**
	 * The overview answers per published form; with none it is an empty object, not a list.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check
	 */
	public function testTheOverviewAnswersPerForm(): void {
		$forms = ['f-melding' => ['submissionsThisMonth' => 41, 'needsCheck' => true, 'findings' => []]];
		$overview = $this->createMock(originalClassName: WebFormOverview::class);
		$overview->method('forms')->willReturn($forms);
		$check = $this->createMock(originalClassName: WebFormBindingCheckInterface::class);

		$response = $this->controller(form: null, check: $check, overview: $overview)->overview();
		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['forms' => $forms], actual: $response->getData());

		$empty = $this->createMock(originalClassName: WebFormOverview::class);
		$empty->method('forms')->willReturn([]);
		$data = $this->controller(form: null, check: $check, overview: $empty)->overview()->getData();
		$this->assertSame(expected: '{"forms":{}}', actual: json_encode(value: $data));
	}//end testTheOverviewAnswersPerForm()

	/**
	 * Without a configured webForm schema the overview answers 503.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check
	 */
	public function testAnUnconfiguredOverviewAnswers503(): void {
		$overview = $this->createMock(originalClassName: WebFormOverview::class);
		$overview->method('forms')->willThrowException(new RuntimeException('not configured'));

		$check = $this->createMock(originalClassName: WebFormBindingCheckInterface::class);
		$response = $this->controller(form: null, check: $check, overview: $overview)->overview();

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
	}//end testAnUnconfiguredOverviewAnswers503()

	/**
	 * The binding screen gets the questions of the form it names and the properties of the destination.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination
	 */
	public function testTheBindingOptionsNameQuestionsAndProperties(): void {
		$questions = [['id' => '11', 'text' => 'Waar is het?', 'type' => 'text', 'required' => true]];
		$properties = [['name' => 'title', 'title' => 'Subject', 'required' => true]];
		$options = $this->createMock(originalClassName: WebFormBindingOptions::class);
		$options->method('formsAvailable')->willReturn(true);
		$options->expects($this->once())->method('questions')->with(5)->willReturn($questions);
		$options->expects($this->once())->method('properties')->with('ticket')->willReturn($properties);
		$check = $this->createMock(originalClassName: WebFormBindingCheckInterface::class);
		$params = [['formsFormId', 0, '5'], ['schema', '', 'ticket']];

		$response = $this->controller(form: null, check: $check, options: $options, params: $params)->bindingOptions();

		$this->assertSame(
			expected: ['formsAvailable' => true, 'questions' => $questions, 'properties' => $properties],
			actual: $response->getData()
		);
	}//end testTheBindingOptionsNameQuestionsAndProperties()
}//end class
