<?php

/**
 * Pipelinq NoteTemplates.
 *
 * The note templates an admin keeps on Algemeen > Notitiesjablonen (board
 * PqAdmin): the shipped list while nothing is configured, the configured list
 * from app config `note_templates` otherwise.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Note
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/note-templates-admin/specs/entity-notes/spec.md#requirement-note-templates-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Note;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\IAppConfig;

/**
 * Reads the note templates; the admin page writes them through the settings endpoint.
 *
 * Mirrors src/services/noteTemplates.js.
 *
 * @spec openspec/changes/note-templates-admin/specs/entity-notes/spec.md#requirement-note-templates-enterprise
 */
class NoteTemplates {

	/**
	 * The app-config key that holds the configured list (JSON; empty = shipped).
	 */
	public const CONFIG_KEY = 'note_templates';

	/**
	 * The record kinds a template can be meant for; `all` is every record.
	 */
	public const SCOPES = ['all', 'client', 'lead'];

	/**
	 * The kinds of note a template writes.
	 */
	public const KINDS = ['note', 'call', 'email', 'meeting'];

	/**
	 * The shipped templates, as board PqAdmin draws them.
	 *
	 * @var array<int, array{id: string, name: string, for: string, kind: string, body: string}>
	 */
	public const DEFAULTS = [
		[
			'id'   => 'eerste-contact',
			'name' => 'Eerste contact',
			'for'  => 'all',
			'kind' => 'call',
			'body' => "Eerste contact met [naam].\nAanleiding: [aanleiding]\nAfspraken: [afspraken]",
		],
		[
			'id'   => 'terugbelgesprek',
			'name' => 'Terugbelgesprek',
			'for'  => 'all',
			'kind' => 'call',
			'body' => "Teruggebeld over [onderwerp].\nUitkomst: [uitkomst]\nVervolg: [vervolg]",
		],
		[
			'id'   => 'klachtafhandeling',
			'name' => 'Klachtafhandeling',
			'for'  => 'client',
			'kind' => 'note',
			'body' => "Klacht: [omschrijving van de klacht]\nOorzaak: [oorzaak]\nOplossing: [oplossing]\nKlant geïnformeerd op: [datum]",
		],
		[
			'id'   => 'kwalificatiegesprek',
			'name' => 'Kwalificatiegesprek',
			'for'  => 'lead',
			'kind' => 'call',
			'body' => "Behoefte: [behoefte]\nBudget: [budget]\nBeslisser: [beslisser]\nTijdpad: [tijdpad]",
		],
		[
			'id'   => 'voorstel-verstuurd',
			'name' => 'Voorstel verstuurd',
			'for'  => 'lead',
			'kind' => 'email',
			'body' => "Voorstel verstuurd op [datum] aan [naam].\nBedrag: [bedrag]\nOpvolgen op: [datum]",
		],
	];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app configuration.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The templates that apply to a record kind: those for `all` and those for the kind.
	 *
	 * @param string $scope The record kind (`client`, `lead`); '' or `all` returns every template.
	 *
	 * @return array<int, array{id: string, name: string, for: string, kind: string, body: string}> The templates.
	 *
	 * @spec openspec/changes/note-templates-admin/specs/entity-notes/spec.md#requirement-note-templates-enterprise
	 */
	public function forScope(string $scope): array {
		$templates = self::parse(raw: $this->appConfig->getValueString(AppIdentity::APP_ID, self::CONFIG_KEY, '')) ?? self::DEFAULTS;
		if ($scope === '' || $scope === 'all') {
			return $templates;
		}

		return array_values(
			array: array_filter(
				array: $templates,
				callback: static fn (array $template): bool => $template['for'] === 'all' || $template['for'] === $scope,
			)
		);
	}//end forScope()

	/**
	 * The configured list, or null when nothing (usable) is configured.
	 *
	 * An empty JSON list is a configured list: the admin removed every template.
	 *
	 * @param string $raw The stored value.
	 *
	 * @return array<int, array{id: string, name: string, for: string, kind: string, body: string}>|null The list.
	 *
	 * @spec openspec/changes/note-templates-admin/specs/entity-notes/spec.md#requirement-note-templates-enterprise
	 */
	public static function parse(string $raw): ?array {
		if (trim(string: $raw) === '' || self::isStorable(raw: $raw) === false) {
			return null;
		}

		$list = [];
		foreach (json_decode(json: $raw, associative: true) as $item) {
			$list[] = [
				'id'   => trim(string: (string) $item['id']),
				'name' => trim(string: (string) $item['name']),
				'for'  => $item['for'],
				'kind' => $item['kind'],
				'body' => (string) $item['body'],
			];
		}

		return $list;
	}//end parse()

	/**
	 * Whether a value may be stored: a JSON list of templates, each with an id,
	 * a name, a text, a known record kind and a known note kind, ids unique.
	 *
	 * @param string $raw The value to store.
	 *
	 * @return bool True when it may be stored.
	 *
	 * @spec openspec/changes/note-templates-admin/specs/entity-notes/spec.md#requirement-note-templates-enterprise
	 */
	public static function isStorable(string $raw): bool {
		$list = json_decode(json: $raw, associative: true);
		if (is_array(value: $list) === false || array_is_list(array: $list) === false) {
			return false;
		}

		$ids = [];
		foreach ($list as $item) {
			if (self::isTemplate(item: $item) === false || isset($ids[$item['id']]) === true) {
				return false;
			}

			$ids[$item['id']] = true;
		}

		return true;
	}//end isStorable()

	/**
	 * Whether one list item is a complete template.
	 *
	 * @param mixed $item The item.
	 *
	 * @return bool True when it is.
	 */
	private static function isTemplate(mixed $item): bool {
		if (is_array(value: $item) === false) {
			return false;
		}

		foreach (['id', 'name', 'body'] as $field) {
			if (is_string(value: $item[$field] ?? null) === false || trim(string: $item[$field]) === '') {
				return false;
			}
		}

		return in_array(needle: $item['for'] ?? null, haystack: self::SCOPES, strict: true) === true
			&& in_array(needle: $item['kind'] ?? null, haystack: self::KINDS, strict: true) === true;
	}//end isTemplate()
}//end class
