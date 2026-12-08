<?php

/**
 * Minimal stub of OpenRegister's RecomputeSelection for pipelinq unit tests.
 *
 * @category Test
 * @package  OCA\OpenRegister\Service\Calculation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation;

/**
 * Minimal RecomputeSelection stub: the filters and the actor, as a job argument.
 */
final class RecomputeSelection {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $filters The filters.
	 * @param string|null          $actor   The user asking.
	 */
	private function __construct(private array $filters, private ?string $actor) {
	}//end __construct()

	/**
	 * The objects the filters match.
	 *
	 * @param array<string, mixed> $filters The filters.
	 * @param string|null          $actor   The user asking.
	 *
	 * @return self
	 */
	public static function ofFilters(array $filters, ?string $actor): self {
		return new self(filters: $filters, actor: $actor);
	}//end ofFilters()

	/**
	 * The queued job's argument.
	 *
	 * @return array<string, mixed>
	 */
	public function toArgument(): array {
		return ['ids' => null, 'filters' => $this->filters, 'actor' => $this->actor];
	}//end toArgument()
}//end class
