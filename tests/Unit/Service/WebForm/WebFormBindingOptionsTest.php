<?php

/**
 * Unit tests for WebFormBindingOptions.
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
 * @spec openspec/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\WebForm;

use OCA\Pipelinq\Service\WebForm\FormsQuestionReader;
use OCA\Pipelinq\Service\WebForm\WebFormBindingCheck;
use OCA\Pipelinq\Service\WebForm\WebFormFinder;
use OCA\Pipelinq\Service\WebForm\WebFormBindingOptions;
use OCA\Pipelinq\Tests\Unit\Service\WebForm\Fakes\FakeContainer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

use PHPUnit\Framework\Attributes\UsesClass;
/**
 * The binding screen gets the Forms form's questions and the destination's properties.
 *
 * @spec openspec/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination
 */
#[CoversClass(WebFormBindingOptions::class)]
#[UsesClass(\OCA\Pipelinq\Service\WebForm\WebFormBindingCheck::class)]
class WebFormBindingOptionsTest extends TestCase {

	/**
	 * The board's form "Melding openbare ruimte": its questions as FormsQuestionReader reads them.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private const QUESTIONS = [
		'11' => ['type' => 'text', 'text' => 'Waar is het?', 'required' => true],
		'12' => ['type' => 'textarea', 'text' => 'Wat is er aan de hand?', 'required' => true],
		'13' => ['type' => 'email', 'text' => 'Uw e-mailadres', 'required' => false],
	];

	/**
	 * The options over a Forms reader and a schema mapper that knows `ticket`.
	 *
	 * @param bool $formsInstalled Whether Nextcloud Forms is there.
	 * @param bool $withMapper     Whether OpenRegister's schema mapper resolves.
	 *
	 * @return WebFormBindingOptions The options.
	 */
	private function options(bool $formsInstalled = true, bool $withMapper = true): WebFormBindingOptions {
		$reader = $this->createMock(originalClassName: FormsQuestionReader::class);
		$reader->method('available')->willReturn($formsInstalled);
		$reader->method('questions')->willReturnCallback(
			static function (int $formId): array {
				if ($formId === 5) {
					return self::QUESTIONS;
				}

				return [];
			}
		);

		$ticket = new class {
			/**
			 * The ticket's properties.
			 *
			 * @return array<string, mixed>
			 */
			public function getProperties(): array {
				return [
					'description' => ['type' => 'string', 'title' => 'Description'],
					'title' => ['type' => 'string', 'title' => 'Subject'],
					'reference' => ['type' => 'string', 'title' => 'Reference', 'readOnly' => true],
					'reporterEmail' => ['type' => 'string', 'required' => true],
				];
			}//end getProperties()

			/**
			 * The ticket's required properties.
			 *
			 * @return array<int, string>
			 */
			public function getRequired(): array {
				return ['title'];
			}//end getRequired()
		};
		$mapper = new class ($ticket) {
			/**
			 * Constructor.
			 *
			 * @param object $ticket The ticket schema.
			 */
			public function __construct(private readonly object $ticket) {
			}//end __construct()

			/**
			 * The schema by slug.
			 *
			 * @param string    $reference     The slug.
			 * @param bool|null $_multitenancy Multitenancy flag.
			 *
			 * @return object The schema.
			 */
			public function find(string $reference, ?bool $_multitenancy = null): object {
				if ($reference === 'bare') {
					return new \stdClass();
				}

				if ($reference !== 'ticket') {
					throw new RuntimeException('Schema not found');
				}

				return $this->ticket;
			}//end find()
		};

		$services = [];
		if ($withMapper === true) {
			$services['OCA\OpenRegister\Db\SchemaMapper'] = $mapper;
		}

		$container = new FakeContainer(services: $services);
		$check = new WebFormBindingCheck(
			container: $container,
			finder: $this->createMock(originalClassName: WebFormFinder::class),
			questions: $reader
		);

		return new WebFormBindingOptions(check: $check, questions: $reader);
	}//end options()

	/**
	 * The questions come in their order with their text, type and whether they are required.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination
	 */
	public function testTheFormsQuestionsComeInTheirOrder(): void {
		$this->assertSame(
			expected: [
				['id' => '11', 'text' => 'Waar is het?', 'type' => 'text', 'required' => true],
				['id' => '12', 'text' => 'Wat is er aan de hand?', 'type' => 'textarea', 'required' => true],
				['id' => '13', 'text' => 'Uw e-mailadres', 'type' => 'email', 'required' => false],
			],
			actual: $this->options()->questions(formsFormId: 5)
		);
	}//end testTheFormsQuestionsComeInTheirOrder()

	/**
	 * Without Nextcloud Forms, or without a form id, there are no questions.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination
	 */
	public function testNoFormsMeansNoQuestions(): void {
		$this->assertSame(expected: [], actual: $this->options(formsInstalled: false)->questions(formsFormId: 5));
		$this->assertFalse(condition: $this->options(formsInstalled: false)->formsAvailable());
		$this->assertSame(expected: [], actual: $this->options()->questions(formsFormId: 0));
	}//end testNoFormsMeansNoQuestions()

	/**
	 * The destination's properties, required first (listed or flagged on the property), read-only ones left out, a title for each.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination
	 */
	public function testTheDestinationsPropertiesRequiredFirst(): void {
		$this->assertSame(
			expected: [
				['name' => 'title', 'title' => 'Subject', 'required' => true],
				['name' => 'reporterEmail', 'title' => 'reporterEmail', 'required' => true],
				['name' => 'description', 'title' => 'Description', 'required' => false],
			],
			actual: $this->options()->properties(schemaRef: 'ticket')
		);
	}//end testTheDestinationsPropertiesRequiredFirst()

	/**
	 * An unknown destination, or no OpenRegister, reads as null.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination
	 */
	public function testAnUnknownDestinationIsNull(): void {
		$this->assertNull(actual: $this->options()->properties(schemaRef: 'survey'));
		$this->assertNull(actual: $this->options()->properties(schemaRef: ''));
		$this->assertNull(actual: $this->options(withMapper: false)->properties(schemaRef: 'ticket'));
	}//end testAnUnknownDestinationIsNull()

	/**
	 * A schema entity that exposes no properties and no required list offers nothing, but is not null.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination
	 */
	public function testASchemaWithoutPropertyAccessorsOffersNothing(): void {
		$this->assertSame(expected: [], actual: $this->options()->properties(schemaRef: 'bare'));
	}//end testASchemaWithoutPropertyAccessorsOffersNothing()
}//end class
