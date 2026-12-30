<?php

/**
 * Pipelinq TicketAppName.
 *
 * The app a ticket is about, as its card names it.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-ticket-keeps-what-it-belongs-to-without-uuids
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Portal;

/**
 * Names the app a ticket is about: with its installed version when the ticket's
 * environment reports it, else the category in the organisation's words.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-ticket-keeps-what-it-belongs-to-without-uuids
 */
final class TicketAppName {

	/**
	 * The app the ticket is about, as its card names it: with the installed version when
	 * the ticket's environment reports that app, else the category in the organisation's words.
	 *
	 * @param array<string, mixed>      $ticket      The ticket as it will be saved.
	 * @param array<string, mixed>|null $environment The ticket's environment, null without one of its client.
	 *
	 * @return string The app, or '' without a category.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-ticket-keeps-what-it-belongs-to-without-uuids
	 */
	public function forTicket(array $ticket, ?array $environment): string {
		$category = $this->text(value: ($ticket['category'] ?? null));
		if ($category === '') {
			return '';
		}

		if ($environment !== null) {
			$title = $this->appTitle(environment: $environment, category: $category);
			if ($title !== '') {
				return $title;
			}
		}

		return (PortalContributionProvider::CATEGORY_LABELS[mb_strtolower($category)] ?? $category);
	}//end forTicket()

	/**
	 * The ticket's app with its installed version, when the environment reports it.
	 *
	 * @param array<string, mixed> $environment The environment.
	 * @param mixed                $category    The ticket's category (the app).
	 *
	 * @return string The title, or '' when the app is not found.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-ticket-keeps-what-it-belongs-to-without-uuids
	 */
	public function appTitle(array $environment, mixed $category): string {
		$wanted = mb_strtolower($this->text(value: $category));
		$apps   = $environment['apps'] ?? [];
		if ($wanted === '' || is_array($apps) === false) {
			return '';
		}

		foreach ($apps as $app) {
			if ($this->isWanted(app: $app, wanted: $wanted) === true) {
				return $this->titleOf(app: $app, category: $category);
			}
		}

		return '';
	}//end appTitle()

	/**
	 * Whether one app of the environment is the one asked for.
	 *
	 * @param mixed  $app    One app of the environment.
	 * @param string $wanted The lower-cased category asked for.
	 *
	 * @return bool True when the entry is an app and the wanted one.
	 */
	private function isWanted(mixed $app, string $wanted): bool {
		return is_array($app) === true
			&& $this->isApp(app: $app, name: $this->text(value: ($app['name'] ?? null)), wanted: $wanted) === true;
	}//end isWanted()

	/**
	 * The app's title: its name, or the category when it has none, followed by its installed version.
	 *
	 * @param array<string, mixed> $app      The app asked for.
	 * @param mixed                $category The category as given.
	 *
	 * @return string The title.
	 */
	private function titleOf(array $app, mixed $category): string {
		$name = $this->text(value: ($app['name'] ?? null));
		if ($name === '') {
			$name = $this->text(value: $category);
		}

		return trim($name . ' ' . $this->text(value: ($app['installedVersion'] ?? null)));
	}//end titleOf()

	/**
	 * Whether an app entry is the wanted one, by its name or its app id.
	 *
	 * @param array<mixed> $app    The app entry.
	 * @param string       $name   The entry's name.
	 * @param string       $wanted The lower-cased wanted name or id.
	 *
	 * @return bool True when the name or the app id matches.
	 */
	private function isApp(array $app, string $name, string $wanted): bool {
		return ($wanted === mb_strtolower($name) || $wanted === mb_strtolower($this->text(value: ($app['appId'] ?? null))));
	}//end isApp()

	/**
	 * A trimmed string, or '' for anything else.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string The text.
	 */
	private function text(mixed $value): string {
		if (is_string($value) === false) {
			return '';
		}

		return trim($value);
	}//end text()

}//end class
