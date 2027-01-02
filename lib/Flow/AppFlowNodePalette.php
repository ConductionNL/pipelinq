<?php

/**
 * Pipelinq App Flow Node Palette
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the flow nodes that show the app's own icon and are offered in every
 * scope share of the node contract.
 *
 * @category Flow
 * @package  OCA\Pipelinq\Flow
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec exclude shared plumbing of the flow nodes that use it, no spec surface of its own.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Flow;

use OCP\IURLGenerator;
use Override;

/**
 * Palette icon and scope of a flow node (the `$urls` property comes from the node).
 *
 * @property IURLGenerator $urls Builds the icon URL.
 *
 * @spec exclude shared plumbing of the flow nodes that use it, no spec surface of its own.
 */
trait AppFlowNodePalette {

	/**
	 * The palette icon: the app's own icon as an absolute URL.
	 *
	 * @return string The icon URL.
	 */
	#[Override]
	public function getIcon(): string {
		return $this->urls->getAbsoluteURL($this->urls->imagePath('pipelinq', 'app.svg'));
	}//end getIcon()

	/**
	 * Available in every scope.
	 *
	 * @param int $scope The scope constant.
	 *
	 * @return bool Always true.
	 */
	#[Override]
	public function isAvailableForScope(int $scope): bool {
		unset($scope);

		return true;
	}//end isAvailableForScope()
}//end trait
