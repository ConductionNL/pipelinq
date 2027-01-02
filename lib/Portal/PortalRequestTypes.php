<?php

/**
 * Pipelinq PortalRequestTypes.
 *
 * The standard kinds of request a client files in the customer portal, and
 * the fields that apply to each kind.
 *
 * @category Portal
 * @package  OCA\Pipelinq\Portal
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/portal-request-types/specs/portal-contribution/spec.md#requirement-a-client-request-names-its-type-and-the-fields-of-that-type
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Portal;

/**
 * Declares the request types and their per-type fields for the createRequest action.
 *
 * A type is a key the ticket stores in `requestType`; which fields a type
 * asks for is the TYPE_FIELDS map. Every choice list ends with Anders and
 * N.v.t., so a client is never forced into a wrong answer; the impact list
 * ends with N.v.t. only, since a number of people has no other answer.
 *
 * @spec openspec/changes/portal-request-types/specs/portal-contribution/spec.md#requirement-a-client-request-names-its-type-and-the-fields-of-that-type
 */
final class PortalRequestTypes {
	/**
	 * The request types in the organisation's words.
	 *
	 * @var array<string, string>
	 */
	public const TYPES = [
		'bug' => 'Bug',
		'storing' => 'Storing',
		'vraag' => 'Vraag',
		'aanvraag' => 'App of omgeving aanvragen',
	];

	/**
	 * Per type its card in the form, as board PtTicketNew draws it: a label
	 * that says what the client does and a line under it.
	 *
	 * @var array<string, array{label: string, description: string}>
	 */
	public const TYPE_CARDS = [
		'bug' => ['label' => 'Bug melden', 'description' => 'Iets werkt anders dan het hoort.'],
		'storing' => ['label' => 'Storing melden', 'description' => 'Iets werkt niet of is niet bereikbaar.'],
		'vraag' => ['label' => 'Vraag stellen', 'description' => 'Over gebruik, je contract of een factuur.'],
		'aanvraag' => ['label' => 'App of omgeving aanvragen', 'description' => 'Een app erbij, een omgeving of meer ruimte.'],
	];

	/**
	 * Per type, the ticket fields that apply besides title and description.
	 *
	 * @var array<string, array<int, string>>
	 */
	public const TYPE_FIELDS = [
		'bug' => ['environment', 'affectedApp', 'noticedAt', 'impactScope'],
		'storing' => ['environment', 'affectedApp', 'noticedAt', 'impactScope'],
		'vraag' => ['environment', 'topic'],
		'aanvraag' => [
			'environment',
			'appToInstall',
			'desiredStart',
			'organisationName',
			'package',
			'userCount',
			'requestedAddress',
			'dataLocation',
		],
	];

	/**
	 * How many people a bug or an outage hinders, ending with N.v.t.
	 *
	 * @var array<string, string>
	 */
	public const IMPACT_SCOPES = [
		'alleenIk' => 'Alleen ik',
		'enkelen' => "Een paar collega's",
		'iedereen' => 'Iedereen',
		'nvt' => 'N.v.t.',
	];

	/**
	 * The subjects a question can be about.
	 *
	 * @var array<string, string>
	 */
	public const TOPICS = [
		'gebruik' => 'Gebruik van een app',
		'account' => 'Account en toegang',
		'facturatie' => 'Facturatie',
		'contract' => 'Contract',
		'koppeling' => 'Koppeling',
	];

	/**
	 * The packages a new environment can be asked for in, as board
	 * commonground/Start names them.
	 *
	 * @var array<string, string>
	 */
	public const PACKAGES = [
		'start' => 'Start',
		'gemeente' => 'Gemeente',
		'gemeentePlus' => 'Gemeente plus',
	];

	/**
	 * Where the data of a new environment can be stored.
	 *
	 * @var array<string, string>
	 */
	public const DATA_LOCATIONS = [
		'nl' => 'Nederland',
		'eu' => 'Europese Unie',
	];

	/**
	 * The fields the createRequest action adds for the request types, in form order.
	 *
	 * @var array<int, string>
	 */
	public const FIELDS = [
		'requestType',
		'environment',
		'affectedApp',
		'topic',
		'appToInstall',
		'noticedAt',
		'impactScope',
		'desiredStart',
		'organisationName',
		'package',
		'userCount',
		'requestedAddress',
		'dataLocation',
	];

	/**
	 * Per field its label and help in the form, before the widgets and
	 * conditions are added (fieldConfigs).
	 *
	 * @var array<string, array<string, string>>
	 */
	public const FIELD_CONFIGS = [
		'requestType' => ['label' => 'Soort ticket'],
		'environment' => ['label' => 'Waar gebeurde het?', 'help' => 'De omgeving waar het om gaat, of Anders of N.v.t.'],
		'affectedApp' => ['label' => 'In welke app?', 'help' => 'De app die het niet goed doet.'],
		'topic' => ['label' => 'Onderwerp van je vraag', 'help' => 'Bij een vraag.'],
		'appToInstall' => ['label' => 'App die je wilt laten installeren', 'help' => 'Bij een aanvraag.'],
		'noticedAt' => ['label' => 'Wanneer zag je het?', 'input' => 'datetime'],
		'impactScope' => ['label' => 'Hoeveel mensen last?', 'help' => "Alleen ik, een paar collega's, iedereen, of N.v.t."],
		'desiredStart' => ['label' => 'Gewenste start', 'help' => 'Bij een aanvraag: vanaf wanneer je het nodig hebt.', 'input' => 'date'],
		'organisationName' => ['label' => 'Naam van je organisatie', 'help' => 'Bij een nieuwe omgeving: voor wie de omgeving is.'],
		'package' => ['label' => 'Pakket', 'help' => 'Bij een nieuwe omgeving.'],
		'userCount' => ['label' => 'Aantal gebruikers', 'help' => 'Bij een nieuwe omgeving: hoeveel mensen gaan ermee werken.', 'input' => 'number'],
		'requestedAddress' => ['label' => 'Gewenst adres', 'help' => 'Het deel voor het platformdomein, bijvoorbeeld noorderwaard.'],
		'dataLocation' => ['label' => 'Waar staan je gegevens?', 'help' => 'Bij een nieuwe omgeving: het land of gebied van de opslag.'],
	];

	/**
	 * The app and collection that offer a client its own environments.
	 */
	public const ENVIRONMENTS_APP = 'stackiq';

	/**
	 * The stackiq collection of the signed-in client's environments.
	 */
	public const ENVIRONMENTS_COLLECTION = 'clientEnvironments';

	/**
	 * Per field the way the portal draws its choices: the type as a radio
	 * card group (`choices`), the per-type lists as choice pills (`pills`).
	 * A portal that does not know a widget drops it and keeps its default
	 * select, so declaring one is safe before the portal ships it.
	 *
	 * @var array<string, string>
	 */
	public const WIDGETS = [
		'requestType' => 'choices',
		'environment' => 'pills',
		'affectedApp' => 'pills',
		'topic' => 'pills',
		'appToInstall' => 'pills',
		'impactScope' => 'pills',
		'package' => 'pills',
		'dataLocation' => 'pills',
	];

	/**
	 * The two answers every choice list offers last.
	 *
	 * @var array<string, string>
	 */
	public const ESCAPES = [
		'anders' => 'Anders',
		'nvt' => 'N.v.t.',
	];

	/**
	 * The fields the createRequest action adds for the request types.
	 *
	 * @return array<int, string> The field names, in form order.
	 *
	 * @spec openspec/changes/portal-request-types/specs/portal-contribution/spec.md#requirement-a-client-request-names-its-type-and-the-fields-of-that-type
	 */
	public static function fields(): array {
		return self::FIELDS;
	}//end fields()

	/**
	 * The createRequest action with the attachments field, the steps and the
	 * draft (PortalRequestSteps). Kept here so the provider depends on one
	 * request-form class only.
	 *
	 * @param array<string, mixed> $action The action without them.
	 *
	 * @return array<string, mixed> The action.
	 *
	 * @spec openspec/changes/portal-request-types/specs/portal-contribution/spec.md#requirement-a-client-request-names-its-type-and-the-fields-of-that-type
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PortalRequestSteps is a stateless
	 *  declaration builder over constants; there is nothing to inject.
	 */
	public static function withSteps(array $action): array {
		$action['fields'][] = PortalRequestSteps::ATTACHMENTS;
		$action['fieldConfigs'][PortalRequestSteps::ATTACHMENTS] = PortalRequestSteps::attachmentsConfig();
		$action['steps'] = PortalRequestSteps::steps();
		$action['draft'] = PortalRequestSteps::DRAFT;
		$action['draftLabel'] = PortalRequestSteps::DRAFT_LABEL;
		return $action;
	}//end withSteps()

	/**
	 * The configs with the environment and its app taking their options from
	 * the client's own environments.
	 *
	 * @param array<string, array<string, mixed>> $configs The field configs.
	 *
	 * @return array<string, array<string, mixed>> The configs.
	 *
	 * @spec openspec/changes/portal-request-options-from-environments/specs/portal-contribution/spec.md#requirement-the-environment-and-app-of-a-request-come-from-the-clients-own-environments
	 */
	private static function withEnvironmentOptions(array $configs): array {
		$configs['environment']['optionsFrom'] = self::environmentOptions();
		$configs['affectedApp']['optionsFrom'] = self::environmentAppOptions();
		return $configs;
	}//end withEnvironmentOptions()

	/**
	 * Where the environment choices come from: the client's own environments
	 * in stackiq (`clientEnvironments`, scoped to the signed-in client by
	 * portaliq), valued by object id and named by host, then Anders and
	 * N.v.t. (board PtTicketNew). The ticket's `environment` holds either a
	 * stackiq object id or one of those two keys; TicketRelationsListener
	 * reads only an id.
	 *
	 * @return array<string, string|array<int, array{value: string, label: string}>> The `optionsFrom` declaration.
	 *
	 * @spec openspec/changes/portal-request-options-from-environments/specs/portal-contribution/spec.md#requirement-the-environment-and-app-of-a-request-come-from-the-clients-own-environments
	 */
	public static function environmentOptions(): array {
		return [
			'app' => self::ENVIRONMENTS_APP,
			'collection' => self::ENVIRONMENTS_COLLECTION,
			'value' => 'id',
			'label' => 'host',
			'extra' => self::escapeOptions(),
		];
	}//end environmentOptions()

	/**
	 * Anders and N.v.t. as option objects, in that order.
	 *
	 * @return array<int, array{value: string, label: string}> The options.
	 *
	 * @spec openspec/changes/ticket-new-step-one/specs/portal-contribution/spec.md#requirement-the-environment-and-app-of-a-request-come-from-the-clients-own-environments
	 */
	private static function escapeOptions(): array {
		$options = [];
		foreach (self::ESCAPES as $value => $label) {
			$options[] = ['value' => $value, 'label' => $label];
		}

		return $options;
	}//end escapeOptions()

	/**
	 * Where the app choices come from: the apps installed on the environment
	 * the client chose, then anders and nvt. Without a readable collection
	 * portaliq drops this and the static app list stays the fallback.
	 *
	 * @return array<string, mixed> The `optionsFrom` declaration.
	 *
	 * @spec openspec/changes/portal-request-options-from-environments/specs/portal-contribution/spec.md#requirement-the-environment-and-app-of-a-request-come-from-the-clients-own-environments
	 */
	public static function environmentAppOptions(): array {
		return [
			'app' => self::ENVIRONMENTS_APP,
			'collection' => self::ENVIRONMENTS_COLLECTION,
			'value' => 'name',
			'label' => 'name',
			'list' => 'apps',
			'dependsOn' => 'environment',
			'extra' => self::escapeOptions(),
		];
	}//end environmentAppOptions()

	/**
	 * The form configuration of those fields. A field that only some types
	 * ask for shows only once one of those types is chosen (`visibleWhen`).
	 *
	 * @return array<string, array<string, mixed>> Per field its label, help and condition.
	 *
	 * @spec openspec/changes/portal-request-types/specs/portal-contribution/spec.md#requirement-a-client-request-names-its-type-and-the-fields-of-that-type
	 */
	public static function fieldConfigs(): array {
		return self::withEnvironmentOptions(configs: self::withTypeConditions(configs: self::FIELD_CONFIGS));
	}//end fieldConfigs()

	/**
	 * The description field of a client request: required, full width, with
	 * its label per type (descriptionLabels).
	 *
	 * @return array<string, mixed> The field config.
	 *
	 * @spec openspec/changes/ticket-new-step-one/specs/portal-contribution/spec.md#requirement-the-first-step-of-a-client-request-asks-in-the-words-of-board-ptticketnew
	 */
	public static function descriptionConfig(): array {
		return [
			'label' => 'Omschrijving',
			'labelWhen' => self::descriptionLabels(),
			'required' => true,
			'size' => 'full',
			'placeholder' => 'Beschrijf je verzoek zo volledig mogelijk',
		];
	}//end descriptionConfig()

	/**
	 * The description's label per type, as board PtTicketNew asks it: what
	 * went wrong for a bug or an outage. Portaliq shows the first label whose
	 * condition the chosen type meets (`labelWhen`), else "Omschrijving".
	 *
	 * @return array<int, array{when: array<string, mixed>, label: string}> The labels.
	 *
	 * @spec openspec/changes/ticket-new-step-one/specs/portal-contribution/spec.md#requirement-the-first-step-of-a-client-request-asks-in-the-words-of-board-ptticketnew
	 */
	public static function descriptionLabels(): array {
		return [
			[
				'when' => ['field' => 'requestType', 'op' => 'in', 'value' => self::typesAsking(field: 'impactScope')],
				'label' => 'Wat ging er mis?',
			],
		];
	}//end descriptionLabels()

	/**
	 * Give each field its widget (WIDGETS), and each field that only some
	 * types ask for a `visibleWhen` on those types.
	 *
	 * @param array<string, array<string, mixed>> $configs Per field its label and help.
	 *
	 * @return array<string, array<string, mixed>> The configs with their widgets and conditions.
	 *
	 * @spec openspec/changes/portal-request-types/specs/portal-contribution/spec.md#requirement-a-client-request-names-its-type-and-the-fields-of-that-type
	 */
	private static function withTypeConditions(array $configs): array {
		foreach (array_keys($configs) as $field) {
			if (isset(self::WIDGETS[$field]) === true) {
				$configs[$field]['widget'] = self::WIDGETS[$field];
			}

			$types = self::typesAsking(field: $field);
			if ($types !== [] && count($types) < count(self::TYPES)) {
				$configs[$field]['visibleWhen'] = ['field' => 'requestType', 'op' => 'in', 'value' => $types];
			}
		}

		return $configs;
	}//end withTypeConditions()

	/**
	 * The request types that ask for a field, in TYPES order.
	 *
	 * @param string $field The field name.
	 *
	 * @return array<int, string> The type keys.
	 *
	 * @spec openspec/changes/portal-request-types/specs/portal-contribution/spec.md#requirement-a-client-request-names-its-type-and-the-fields-of-that-type
	 */
	private static function typesAsking(string $field): array {
		$types = [];
		foreach (self::TYPE_FIELDS as $type => $fields) {
			if (in_array($field, $fields, true) === true) {
				$types[] = $type;
			}
		}

		return $types;
	}//end typesAsking()

	/**
	 * The static choice lists of the type fields, each ending with Anders and
	 * N.v.t. (the impact list with N.v.t. only).
	 *
	 * @return array<string, array{type: string, options: array<int, array{value: string, label: string}>}> Per field its provider.
	 *
	 * @spec openspec/changes/portal-request-types/specs/portal-contribution/spec.md#requirement-a-client-request-names-its-type-and-the-fields-of-that-type
	 */
	public static function optionsProviders(): array {
		$apps = array_diff_key(
			PortalContributionProvider::CATEGORY_LABELS,
			array_flip(['omgeving', 'werkplek', 'contract'])
		);

		return [
			'requestType' => self::typeCards(),
			'affectedApp' => self::provider(labels: $apps + self::ESCAPES),
			'topic' => self::provider(labels: self::TOPICS + self::ESCAPES),
			'appToInstall' => self::provider(labels: $apps + self::ESCAPES),
			'impactScope' => self::provider(labels: self::IMPACT_SCOPES),
			'package' => self::provider(labels: self::PACKAGES + self::ESCAPES),
			'dataLocation' => self::provider(labels: self::DATA_LOCATIONS + self::ESCAPES),
		];
	}//end optionsProviders()

	/**
	 * The request types as a static provider of cards with their line.
	 *
	 * @return array{type: string, options: array<int, array{value: string, label: string, description: string}>} The provider.
	 *
	 * @spec openspec/changes/ticket-new-step-one/specs/portal-contribution/spec.md#requirement-the-first-step-of-a-client-request-asks-in-the-words-of-board-ptticketnew
	 */
	private static function typeCards(): array {
		$options = [];
		foreach (self::TYPE_CARDS as $value => $card) {
			$options[] = ['value' => $value, 'label' => $card['label'], 'description' => $card['description']];
		}

		return ['type' => 'static', 'options' => $options];
	}//end typeCards()

	/**
	 * One static provider over a key => label map.
	 *
	 * @param array<string, string> $labels The choices, in order.
	 *
	 * @return array{type: string, options: array<int, array{value: string, label: string}>} The provider.
	 */
	private static function provider(array $labels): array {
		$options = [];
		foreach ($labels as $value => $label) {
			$options[] = ['value' => (string)$value, 'label' => $label];
		}

		return ['type' => 'static', 'options' => $options];
	}//end provider()
}//end class
