<?php

/**
 * ContactLineLabeller: a provider without text generation labels nothing.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ContactLineLabeller;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The labeller over a container answering a provider of the wrong shape.
 */
#[CoversClass(\OCA\Pipelinq\Service\ContactLineLabeller::class)]
class ContactLineLabellerTest extends TestCase {

	/**
	 * A provider that cannot generate text is no provider: no lines are labelled.
	 *
	 * @return void
	 */
	public function testAProviderWithoutTextGenerationLabelsNothing(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())->method('get')->with(ContactLineLabeller::PROVIDER_CLASS)->willReturn(new \stdClass());

		$labeller = new ContactLineLabeller(container: $container, logger: $this->createMock(LoggerInterface::class));

		$this->assertSame([], $labeller->labels(lines: ['Anna de Vries', 'anna@voorbeeld.nl'], userId: 'rep'));
	}//end testAProviderWithoutTextGenerationLabelsNothing()
}//end class
