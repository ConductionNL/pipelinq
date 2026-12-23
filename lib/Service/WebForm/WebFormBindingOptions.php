<?php

/**
 * What the binding screen offers (board PqIntakeForm, "Koppeling: per vraag het veld van het verzoek").
 *
 * The questions of the bound Nextcloud Forms form as Forms holds them now
 * (text, type, required), and the properties of the destination a question
 * can fill (name, title, required). Reading only: saving a binding stays a
 * save of the webForm, checked on every save path (WebFormBindingListener).
 *
 * This class names no class of another app: Forms is read through
 * FormsQuestionReader, the destination schema through WebFormBindingCheck,
 * the same schema the check judges the binding against.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\WebForm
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

namespace OCA\Pipelinq\Service\WebForm;


/**
 * Reads a Forms form's questions and a destination's properties for the binding screen.
 *
 * @spec openspec/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination
 */
class WebFormBindingOptions {

	/**
	 * Constructor.
	 *
	 * @param WebFormBindingCheck $check     Resolves the destination schema.
	 * @param FormsQuestionReader $questions Reads the Forms form's questions.
	 *
	 * @spec exclude constructor wiring only; it makes no decision a requirement can describe
	 */
	public function __construct(
		private readonly WebFormBindingCheck $check,
		private readonly FormsQuestionReader $questions,
	) {

	}//end __construct()

	/**
	 * Whether Nextcloud Forms is installed.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination
	 */
	public function formsAvailable(): bool {
		return $this->questions->available();

	}//end formsAvailable()

	/**
	 * The form's questions in their order: `{ id, text, type, required }`.
	 *
	 * @param int $formsFormId The Nextcloud Forms form id.
	 *
	 * @return array<int, array{id: string, text: string, type: string, required: bool}>
	 *
	 * @spec openspec/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination
	 */
	public function questions(int $formsFormId): array {
		if ($formsFormId <= 0 || $this->questions->available() === false) {
			return [];
		}

		$list = [];
		foreach ($this->questions->questions(formId: $formsFormId) as $id => $question) {
			$list[] = [
				'id' => (string)$id,
				'text' => (string)($question['text'] ?? ''),
				'type' => (string)($question['type'] ?? ''),
				'required' => (($question['required'] ?? false) === true),
			];
		}

		return $list;

	}//end questions()

	/**
	 * The properties a question can fill on the destination: `{ name, title, required }`, required first.
	 *
	 * Read-only properties are left out: no submit may set them.
	 *
	 * @param string $schemaRef The destination schema (slug or id).
	 *
	 * @return array<int, array{name: string, title: string, required: bool}>|null The properties, null when the schema does not resolve.
	 *
	 * @spec openspec/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination
	 */
	public function properties(string $schemaRef): ?array {
		$schema = null;
		if ($schemaRef !== '') {
			$schema = $this->check->destinationSchema(schemaRef: $schemaRef);
		}

		if ($schema === null) {
			return null;
		}

		$list = $this->writableProperties(schema: $schema);
		usort($list, static fn (array $a, array $b): int => ((int)$b['required'] <=> (int)$a['required']));

		return $list;

	}//end properties()

	/**
	 * The schema's writable properties as `{ name, title, required }`, in schema order.
	 *
	 * @param object $schema The schema entity.
	 *
	 * @return array<int, array{name: string, title: string, required: bool}> The properties.
	 *
	 * @spec openspec/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination
	 */
	private function writableProperties(object $schema): array {
		$required = $this->requiredOf(schema: $schema);
		$list = [];
		foreach ($this->propertiesOf(schema: $schema) as $name => $property) {
			if (is_array($property) === false || ($property['readOnly'] ?? false) === true) {
				continue;
			}

			$list[] = [
				'name' => (string)$name,
				'title' => (string)($property['title'] ?? $name),
				'required' => (in_array((string)$name, $required, true) === true || ($property['required'] ?? false) === true),
			];
		}

		return $list;
	}//end writableProperties()

	/**
	 * The schema's properties by name.
	 *
	 * @param object $schema The schema entity.
	 *
	 * @return array<mixed>
	 */
	private function propertiesOf(object $schema): array {
		if (method_exists($schema, 'getProperties') === false) {
			return [];
		}

		return (array)$schema->getProperties();

	}//end propertiesOf()

	/**
	 * The names the schema lists as required.
	 *
	 * @param object $schema The schema entity.
	 *
	 * @return array<int, string>
	 */
	private function requiredOf(object $schema): array {
		if (method_exists($schema, 'getRequired') === false) {
			return [];
		}

		return array_map('strval', array_values((array)$schema->getRequired()));

	}//end requiredOf()
}//end class
