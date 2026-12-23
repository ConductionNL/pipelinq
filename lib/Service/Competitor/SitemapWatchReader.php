<?php

/**
 * Pipelinq SitemapWatchReader.
 *
 * A sitemap is the most honest source a competitor publishes: it lists every
 * page they want found, and it says when each one last changed. Diffing it
 * answers "what did they publish, and what did they quietly rewrite" without
 * reading anything they did not put in front of a crawler.
 *
 * TWO LISTS, NEVER ONE. New locations and changed locations are different
 * things to a marketer: a new page is a topic they have decided to own, and a
 * changed page is one they think is not working. Collapsing them would lose
 * the more interesting half.
 *
 * A LOCATION WITHOUT A `lastmod` IS UNCHANGED ONCE SEEN. Plenty of sitemaps
 * carry no dates at all, and treating a dateless location as changed on every
 * run would report the competitor's entire site every night, which is the same
 * as reporting nothing.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Competitor
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/marketing-competitor-watches/spec.md#requirement-a-sitemap-watch-reports-new-and-changed-locations
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Competitor;

use OCA\Pipelinq\Service\Egress\ConnectorEgress;
use OCA\Pipelinq\Service\Egress\EgressResult;
use SimpleXMLElement;

/**
 * New and changed locations out of a sitemap.
 *
 * @spec openspec/specs/marketing-competitor-watches/spec.md#requirement-a-sitemap-watch-reports-new-and-changed-locations
 *
 * @SuppressWarnings(PHPMD.StaticAccess) The named constructors of the
 *  immutable result type this class returns (WatchOutcome). A value
 *  object's own factory is not the hidden dependency StaticAccess exists
 *  to catch: there is nothing here that could be injected, and the
 *  alternative is a constructor call whose argument order says less than
 *  the method name does.
 */
class SitemapWatchReader {

	/**
	 * How deep a sitemap index is followed. One level is what the protocol
	 * itself allows; a deeper nest is a misconfiguration, not a feature.
	 *
	 * @var int
	 */
	public const MAX_DEPTH = 1;

	/**
	 * Locations read from one sitemap tree, at most.
	 *
	 * @var int
	 */
	public const MAX_LOCATIONS = 5000;

	/**
	 * Constructor.
	 *
	 * @param ConnectorEgress $egress The single outbound seam.
	 *
	 * @spec openspec/specs/marketing-competitor-watches/spec.md#requirement-a-sitemap-watch-reports-new-and-changed-locations
	 */
	public function __construct(
		private ConnectorEgress $egress,
	) {
	}//end __construct()

	/**
	 * Read a sitemap and report what is new and what changed since the
	 * locations already recorded.
	 *
	 * @param string $url The sitemap URL.
	 * @param array<string, string> $previous Location to stamp, as last seen.
	 * @param string $sourceId The OpenConnector source to read it through.
	 *
	 * @return WatchOutcome The new and changed locations, or the reason there are none.
	 *
	 * @spec openspec/specs/marketing-competitor-watches/spec.md#requirement-a-sitemap-watch-reports-new-and-changed-locations
	 */
	public function read(string $url, array $previous, string $sourceId = ''): WatchOutcome {
		$current = $this->collect(url: $url, hop: new SitemapHop(sourceId: $sourceId, depth: 0));
		if (is_array($current) === false) {
			return WatchOutcome::failed(outcome: $current->outcome, reason: $current->reason);
		}

		$items = self::items(diff: $this->diff(previous: $previous, current: $current));

		return WatchOutcome::seen(items: $items, state: ['locations' => $current]);
	}//end read()

	/**
	 * One item per new location, then one per changed location.
	 *
	 * @param array{new: array<string, string>, changed: array<string, string>} $diff The new and changed locations.
	 *
	 * @return array<int, array<string, string>>
	 */
	private static function items(array $diff): array {
		$items = [];
		foreach ($diff['new'] as $loc => $stamp) {
			$items[] = ['url' => (string)$loc, 'title' => (string)$loc, 'summary' => 'New in the sitemap.', 'stamp' => (string)$stamp];
		}

		foreach ($diff['changed'] as $loc => $stamp) {
			$items[] = ['url' => (string)$loc, 'title' => (string)$loc, 'summary' => 'Changed in the sitemap.', 'stamp' => (string)$stamp];
		}

		return $items;
	}//end items()

	/**
	 * What is new and what changed between two sitemap states.
	 *
	 * @param array<string, string> $previous Location to stamp, as last seen.
	 * @param array<string, string> $current Location to stamp, as read now.
	 *
	 * @return array{new: array<string, string>, changed: array<string, string>}
	 *
	 * @spec openspec/specs/marketing-competitor-watches/spec.md#requirement-a-sitemap-watch-reports-new-and-changed-locations
	 */
	public function diff(array $previous, array $current): array {
		$new = [];
		$changed = [];
		foreach ($current as $loc => $stamp) {
			if (array_key_exists($loc, $previous) === false) {
				$new[$loc] = $stamp;
				continue;
			}

			if ($this->stampMoved(before: (string)$previous[$loc], after: (string)$stamp) === true) {
				$changed[$loc] = $stamp;
			}
		}

		return ['new' => $new, 'changed' => $changed];
	}//end diff()

	/**
	 * Whether a location's stamp differs, ignoring a missing stamp on either side.
	 *
	 * @param string $before The stamp as last seen.
	 * @param string $after  The stamp as read now.
	 *
	 * @return bool
	 */
	private function stampMoved(string $before, string $after): bool {
		$before = trim($before);
		$after = trim($after);
		return $before !== '' && $after !== '' && $before !== $after;
	}//end stampMoved()

	/**
	 * Parse one sitemap document.
	 *
	 * @param string $document The sitemap or sitemap index.
	 *
	 * @return array{index: bool, locations: array<string, string>}|null The state, or null when it is not a sitemap.
	 *
	 * @spec openspec/specs/marketing-competitor-watches/spec.md#requirement-a-sitemap-watch-reports-new-and-changed-locations
	 */
	public function parse(string $document): ?array {
		$xml = $this->load(document: $document);
		if ($xml === null) {
			return null;
		}

		$isIndex = (isset($xml->sitemap) === true);
		$children = ($xml->url ?? null);
		if ($isIndex === true) {
			$children = $xml->sitemap;
		}

		if ($children === null) {
			return null;
		}

		return ['index' => $isIndex, 'locations' => $this->locationsOf(children: $children)];
	}//end parse()

	/**
	 * Parse the document as XML, with libxml's own errors collected rather
	 * than logged: a competitor's sitemap being slightly invalid is not our
	 * incident.
	 *
	 * @param string $document The document.
	 *
	 * @return SimpleXMLElement|null The root, or null.
	 */
	private function load(string $document): ?SimpleXMLElement {
		return (new QuietXmlParser())->parse(document: $document);
	}//end load()

	/**
	 * The `<loc>` entries of a `<urlset>` or `<sitemapindex>`, each with its
	 * `<lastmod>` or an empty string.
	 *
	 * @param SimpleXMLElement $children The `<url>` or `<sitemap>` elements.
	 *
	 * @return array<string, string> Location to stamp.
	 */
	private function locationsOf(SimpleXMLElement $children): array {
		$locations = [];
		foreach ($children as $child) {
			$loc = trim((string)$child->loc);
			if ($loc === '') {
				continue;
			}

			$locations[$loc] = trim((string)$child->lastmod);
			if (count($locations) >= self::MAX_LOCATIONS) {
				break;
			}
		}

		return $locations;
	}//end locationsOf()

	/**
	 * Read a sitemap, following an index one level.
	 *
	 * @param string     $url The sitemap URL.
	 * @param SitemapHop $hop The source and how deep we already are.
	 *
	 * @return array<string, string>|WatchOutcome The locations, or the failure.
	 */
	private function collect(string $url, SitemapHop $hop): array|WatchOutcome {
		$parsed = $this->fetchParsed(url: $url, hop: $hop);
		if ($parsed instanceof WatchOutcome) {
			return $parsed;
		}

		if ($parsed['index'] === false) {
			return $parsed['locations'];
		}

		if ($hop->depth >= self::MAX_DEPTH) {
			return WatchOutcome::failed(
				outcome: EgressResult::UNPARSABLE,
				reason: 'The sitemap index at ' . $url . ' nests deeper than one level.'
			);
		}

		return $this->collectIndex(children: array_keys($parsed['locations']), hop: $hop->deeper());
	}//end collect()

	/**
	 * Fetch one sitemap document and parse it.
	 *
	 * @param string     $url The sitemap URL.
	 * @param SitemapHop $hop The source and how deep we already are.
	 *
	 * @return array{index: bool, locations: array<string, string>}|WatchOutcome The parsed state, or the failure.
	 */
	private function fetchParsed(string $url, SitemapHop $hop): array|WatchOutcome {
		$result = $this->egress->readUrl(configKey: CompetitorWatchService::SOURCE_KEY, url: $url, sourceId: $hop->sourceId);
		if ($result->succeeded === false) {
			return WatchOutcome::failed(outcome: (string)$result->failure, reason: $result->reason);
		}

		return ($this->parse(document: $result->body) ?? WatchOutcome::failed(
			outcome: EgressResult::UNPARSABLE,
			reason: 'The answer from ' . $url . ' is not a sitemap.'
		));
	}//end fetchParsed()

	/**
	 * The locations of an index's child sitemaps, in order; a failing child is skipped.
	 *
	 * @param array<int, int|string> $children The child sitemap URLs.
	 * @param SitemapHop             $hop      The source and the children's depth.
	 *
	 * @return array<string, string> The merged locations, the first stamp of a location kept.
	 */
	private function collectIndex(array $children, SitemapHop $hop): array {
		$locations = [];
		foreach ($children as $child) {
			$nested = $this->collect(url: (string)$child, hop: $hop);
			if (is_array($nested) === false) {
				continue;
			}

			$locations = ($locations + $nested);
			if (count($locations) >= self::MAX_LOCATIONS) {
				break;
			}
		}

		return $locations;
	}//end collectIndex()
}//end class
