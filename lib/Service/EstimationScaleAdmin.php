<?php

/**
 * Pipelinq EstimationScaleAdmin.
 *
 * What the admin page's Schattingsschalen section reads and writes: the
 * estimation scales, a new set, and switching a set on or off.
 *
 * ONE ACTIVE SET PER SCOPE. Switching a set on goes through
 * ProgrammeEstimationService::mayActivate(), so a second active set in one
 * scope is refused here, server-side, and the page only says so.
 *
 * A NEW SET STARTS OFF. Adding a set never turns off the one in use; the
 * admin switches the old one off and the new one on, as the board's hint says.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/project-portfolio/spec.md#requirement-an-admin-shall-keep-the-estimation-scales-on-the-admin-page-req-prj-010
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

/**
 * Lists, adds and switches estimation scales for the admin page.
 *
 * @spec openspec/specs/project-portfolio/spec.md#requirement-an-admin-shall-keep-the-estimation-scales-on-the-admin-page-req-prj-010
 */
class EstimationScaleAdmin {
	/**
	 * The app-config key holding the estimation scale schema id.
	 */
	private const SCHEMA_KEY = 'estimationScale_schema';

	/**
	 * Constructor.
	 *
	 * @param ProgrammePortfolioService  $portfolio  Reads and writes the programme schemas.
	 * @param ProgrammeEstimationService $estimation Decides whether a scale may be activated.
	 */
	public function __construct(
		private readonly ProgrammePortfolioService $portfolio,
		private readonly ProgrammeEstimationService $estimation,
	) {
	}//end __construct()

	/**
	 * Every scale, scope first, then name.
	 *
	 * @return array<int, array{id: string, name: string, scope: string, points: array<int, array{label: string, weight: float}>, active: bool}>
	 *
	 * @spec openspec/specs/project-portfolio/spec.md#requirement-an-admin-shall-keep-the-estimation-scales-on-the-admin-page-req-prj-010
	 */
	public function list(): array {
		$scales = array_map(
			fn (array $row): array => $this->present(row: $row),
			$this->portfolio->read(schemaKey: self::SCHEMA_KEY, filters: [])
		);
		usort(
			$scales,
			static fn (array $one, array $two): int => [$one['scope'], $one['name']] <=> [$two['scope'], $two['name']]
		);

		return $scales;
	}//end list()

	/**
	 * Add a set, switched off.
	 *
	 * @param string $name   What the set is called.
	 * @param string $scope  `instance`, or what the set estimates.
	 * @param string $values The labels, separated by commas.
	 *
	 * @return array{status: int, error?: string} 201 when it landed; 400 on missing
	 *     input, 500 when the write failed.
	 *
	 * @spec openspec/specs/project-portfolio/spec.md#requirement-an-admin-shall-keep-the-estimation-scales-on-the-admin-page-req-prj-010
	 */
	public function create(string $name, string $scope, string $values): array {
		$points = $this->pointsFrom(values: $values);
		if (trim($name) === '' || trim($scope) === '' || $points === []) {
			return ['status' => 400, 'error' => 'A set needs a name, a scope and at least one value.'];
		}

		$written = $this->portfolio->write(
			schemaKey: self::SCHEMA_KEY,
			object: ['name' => trim($name), 'scope' => trim($scope), 'points' => $points, 'active' => false]
		);

		if ($written === true) {
			return ['status' => 201];
		}

		return ['status' => 500, 'error' => 'The set could not be saved.'];
	}//end create()

	/**
	 * Switch a set on or off. Switching on is refused while another set in
	 * the same scope is on.
	 *
	 * @param string $id     The scale's id.
	 * @param bool   $active Whether to switch it on.
	 *
	 * @return array{status: int, error?: string, blocking?: string} 200 when it landed;
	 *     404 for an unknown id; 409 with the name of the set in the way.
	 *
	 * @spec openspec/specs/project-portfolio/spec.md#requirement-an-estimation-scale-shall-be-administered-with-one-active-set-per-scope-req-prj-004
	 */
	public function setActive(string $id, bool $active): array {
		$scales = $this->list();
		$scale = $this->byId(scales: $scales, id: trim($id));
		if ($scale === null) {
			return ['status' => 404, 'error' => 'No such estimation scale.'];
		}

		if ($active === true) {
			$answer = $this->estimation->mayActivate(scale: $scale, existingScales: $scales);
			if ($answer['allowed'] === false) {
				return ['status' => 409, 'error' => $answer['reason'], 'blocking' => $this->activeNameIn(scales: $scales, scope: $scale['scope'])];
			}
		}

		$object = $scale;
		unset($object['id']);
		$object['active'] = $active;
		$written = $this->portfolio->write(schemaKey: self::SCHEMA_KEY, object: $object, uuid: $scale['id']);

		if ($written === true) {
			return ['status' => 200];
		}

		return ['status' => 500, 'error' => 'The set could not be saved.'];
	}//end setActive()

	/**
	 * The points a comma-separated list stands for. A numeric label weighs
	 * its number; any other label weighs its position, so S, M, L, XL reads
	 * 1, 2, 3, 4.
	 *
	 * @param string $values The labels, separated by commas.
	 *
	 * @return array<int, array{label: string, weight: float}>
	 *
	 * @spec openspec/specs/project-portfolio/spec.md#requirement-an-admin-shall-keep-the-estimation-scales-on-the-admin-page-req-prj-010
	 */
	public function pointsFrom(string $values): array {
		$labels = array_values(array_filter(array_map('trim', explode(',', $values)), static fn (string $label): bool => $label !== ''));

		$points = [];
		foreach ($labels as $position => $label) {
			$number = str_replace(',', '.', $label);
			$weight = (float)($position + 1);
			if (is_numeric($number) === true) {
				$weight = (float)$number;
			}

			$points[] = ['label' => $label, 'weight' => $weight];
		}

		return $points;
	}//end pointsFrom()

	/**
	 * One stored row as the page reads it.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return array{id: string, name: string, scope: string, points: array<int, array{label: string, weight: float}>, active: bool}
	 */
	private function present(array $row): array {
		$points = [];
		foreach ((array)($row['points'] ?? []) as $point) {
			if (is_array($point) === true && trim((string)($point['label'] ?? '')) !== '') {
				$points[] = ['label' => (string)$point['label'], 'weight' => (float)($point['weight'] ?? 0)];
			}
		}

		return [
			'id'     => trim((string)($row['id'] ?? $row['uuid'] ?? ($row['@self']['id'] ?? ''))),
			'name'   => (string)($row['name'] ?? ''),
			'scope'  => trim((string)($row['scope'] ?? '')),
			'points' => $points,
			'active' => ($row['active'] ?? false) === true,
		];
	}//end present()

	/**
	 * The scale with this id.
	 *
	 * @param array<int, array<string, mixed>> $scales The scales.
	 * @param string                           $id     The id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function byId(array $scales, string $id): ?array {
		if ($id === '') {
			return null;
		}

		foreach ($scales as $scale) {
			if ($scale['id'] === $id) {
				return $scale;
			}
		}

		return null;
	}//end byId()

	/**
	 * The name of the active set in a scope, empty when none is.
	 *
	 * @param array<int, array<string, mixed>> $scales The scales.
	 * @param string                           $scope  The scope.
	 *
	 * @return string
	 */
	private function activeNameIn(array $scales, string $scope): string {
		foreach ($scales as $scale) {
			if ($scale['active'] === true && $scale['scope'] === $scope) {
				return (string)$scale['name'];
			}
		}

		return '';
	}//end activeNameIn()
}//end class
