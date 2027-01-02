<?php

/**
 * Pipelinq SegmentRuleTree.
 *
 * Reads a segment's stored rules as one group tree (design D3): a group stays
 * itself with its type upper-cased; a bare condition, a list, a group without a
 * type, or nothing becomes an AND group around what was there. Also measures how
 * many groups deep a tree goes, so a request cannot recurse without end (D1).
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Marketing
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-03-segment-groups-its-rules/design.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Marketing;

/**
 * Normalises a segment rule tree and measures its depth.
 *
 * @spec openspec/changes/archive/2026-12-03-segment-groups-its-rules/design.md
 */
class SegmentRuleTree {

	/**
	 * The deepest nesting of groups a tree may have, the root counted as one.
	 */
	public const MAX_DEPTH = 5;

	/**
	 * The group types.
	 */
	private const GROUP_TYPES = ['AND', 'OR', 'NOT'];

	/**
	 * The rules as one group.
	 *
	 * @param mixed $rules The stored or submitted rules.
	 *
	 * @return array<string, mixed> A group: `type` AND, OR or NOT, and `children`.
	 *
	 * @spec openspec/changes/archive/2026-12-03-segment-groups-its-rules/design.md
	 */
	public function normalise(mixed $rules): array {
		if (is_array($rules) === false || $rules === []) {
			return ['type' => 'AND', 'children' => []];
		}

		if (array_is_list($rules) === true) {
			return ['type' => 'AND', 'children' => $rules];
		}

		return $this->normaliseNode(rules: $rules);
	}//end normalise()

	/**
	 * A single node as a group: a typed group keeps its type, a group without a type becomes AND,
	 * and a single rule is wrapped in an AND group.
	 *
	 * @param array<string, mixed> $rules The node, not a list.
	 *
	 * @return array<string, mixed> The group.
	 */
	private function normaliseNode(array $rules): array {
		$type = $this->groupType(node: $rules);
		if ($type !== null) {
			$rules['type'] = $type;
			return $rules;
		}

		if (array_key_exists('children', $rules) === true && array_key_exists('field', $rules) === false) {
			return array_merge(['type' => 'AND'], $rules);
		}

		return ['type' => 'AND', 'children' => [$rules]];
	}//end normaliseNode()

	/**
	 * How many groups deep a tree goes; a lone condition is 0, a group of conditions 1.
	 *
	 * Stops counting past MAX_DEPTH + 1, which is all a caller needs to refuse.
	 *
	 * @param array<string, mixed> $node The tree.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/archive/2026-12-03-segment-groups-its-rules/design.md
	 */
	public function depth(array $node): int {
		return $this->depthBelow(node: $node, level: 0);
	}//end depth()

	/**
	 * The path of the first group past MAX_DEPTH, or null when the tree fits.
	 *
	 * Paths are written as the validator writes them: `$` for the root, then
	 * `.children[i]` per level, so the sixth group of a single chain reads
	 * `$.children[0].children[0].children[0].children[0].children[0]`.
	 *
	 * @param array<string, mixed> $node The tree.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/marketing-segmentation/spec.md#requirement-stored-rules-read-as-one-group
	 */
	public function pathPastDepth(array $node): ?string {
		return $this->pathPastDepthAt(node: $node, path: '$');
	}//end pathPastDepth()

	/**
	 * The path of the first group past MAX_DEPTH at or under a node.
	 *
	 * @param array<string, mixed> $node The node.
	 * @param string               $path The node's path; each `.children[i]` in it is a group above it.
	 *
	 * @return string|null
	 */
	private function pathPastDepthAt(array $node, string $path): ?string {
		if ($this->groupType(node: $node) === null) {
			return null;
		}

		if (substr_count($path, '.children[') >= self::MAX_DEPTH) {
			return $path;
		}

		return $this->childPathPastDepth(node: $node, path: $path);
	}//end pathPastDepthAt()

	/**
	 * The path of the first descendant that sits too deep, or null when none does.
	 *
	 * @param array<string, mixed> $node The group node.
	 * @param string               $path The node's path.
	 *
	 * @return string|null The path of the too-deep node, or null.
	 */
	private function childPathPastDepth(array $node, string $path): ?string {
		foreach ((array)($node['children'] ?? []) as $index => $child) {
			if (is_array($child) === false) {
				continue;
			}

			$found = $this->pathPastDepthAt(node: $child, path: sprintf('%s.children[%d]', $path, $index));
			if ($found !== null) {
				return $found;
			}
		}

		return null;
	}//end childPathPastDepth()

	/**
	 * The depth of a node found at a given level.
	 *
	 * @param array<string, mixed> $node  The node.
	 * @param int                  $level The groups above it.
	 *
	 * @return int
	 */
	private function depthBelow(array $node, int $level): int {
		if ($this->groupType(node: $node) === null || $level > self::MAX_DEPTH) {
			return $level;
		}

		$deepest = ($level + 1);
		foreach ((array)($node['children'] ?? []) as $child) {
			if (is_array($child) === true) {
				$deepest = max($deepest, $this->depthBelow(node: $child, level: ($level + 1)));
			}
		}

		return $deepest;
	}//end depthBelow()

	/**
	 * The upper-cased group type of a node, or null for a condition.
	 *
	 * @param array<string, mixed> $node The node.
	 *
	 * @return string|null
	 */
	private function groupType(array $node): ?string {
		$type = ($node['type'] ?? null);
		if (is_string($type) === false || in_array(strtoupper($type), self::GROUP_TYPES, true) === false) {
			return null;
		}

		return strtoupper($type);
	}//end groupType()
}//end class
