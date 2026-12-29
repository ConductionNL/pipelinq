<?php

/**
 * The failure paths of the website forms to leads repair step.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/website-enquiry-intake/spec.md#requirement-a-website-form-submits-into-the-destination-it-names
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\WebForm;

use OCA\Pipelinq\Service\WebForm\WebFormFinder;
use OCA\Pipelinq\Service\WebForm\WebFormLeadDefaults;
use OCA\Pipelinq\Tests\Unit\Service\Support\ConfigRegisterResolver;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

class WebFormLeadDefaultsFailureTest extends TestCase {

	/**
	 * The ticket form that shipped before the change.
	 *
	 * @return array<string, mixed>
	 */
	private function oldTicketForm(): array {
		$form = json_decode((string)file_get_contents(__DIR__ . '/Fixtures/shipped-ticket-contact-form.json'), true);
		$form['id'] = 'form-1';

		return $form;
	}//end oldTicketForm()

	/**
	 * A defaults service over the given finder and container.
	 *
	 * @param WebFormFinder      $finder    The finder.
	 * @param ContainerInterface $container The container.
	 * @param LoggerInterface    $logger    The logger.
	 *
	 * @return WebFormLeadDefaults
	 */
	private function defaults(WebFormFinder $finder, ContainerInterface $container, LoggerInterface $logger): WebFormLeadDefaults {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('20');

		return new WebFormLeadDefaults($finder, $container, $logger, new ConfigRegisterResolver(appConfig: $config));
	}//end defaults()

	/**
	 * A finder that cannot read the forms counts both keys as failed and logs it.
	 */
	public function testAnUnreadableFormListIsCountedAsFailed(): void {
		$finder = $this->createMock(WebFormFinder::class);
		$finder->method('publishedByKey')->willThrowException(new RuntimeException('register offline'));
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('info')->with(
			$this->stringContains('could not be read'),
			['exception' => 'register offline']
		);

		$result = $this->defaults(finder: $finder, container: $container, logger: $logger)->run();

		$this->assertSame(['moved' => 0, 'skipped' => 0, 'failed' => 2], $result);
	}//end testAnUnreadableFormListIsCountedAsFailed()

	/**
	 * A failing save is counted as failed and logged with the form id.
	 */
	public function testAFailingSaveIsCountedAsFailed(): void {
		$finder = $this->createMock(WebFormFinder::class);
		$form = $this->oldTicketForm();
		$finder->method('publishedByKey')->willReturnCallback(
			static function (string $key) use ($form): array {
				$form['mapping']['fixed']['source'] = $key;
				return $form;
			}
		);
		$finder->method('schemaId')->willReturn('40');
		$objects = new class () {

			/**
			 * @param array<string, mixed> $object  The object.
			 * @param mixed                $options The save options.
			 * @param bool                 $_rbac   Unused.
			 * @param bool                 $_multitenancy Unused.
			 *
			 * @throws RuntimeException Always.
			 */
			public function saveObject(array $object, mixed $options = null, bool $_rbac = true, bool $_multitenancy = true): never {
				throw new RuntimeException('save refused');
			}//end saveObject()
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('warning')->with(
			$this->stringContains('could not be moved'),
			['form' => 'form-1', 'exception' => 'save refused']
		);

		$result = $this->defaults(finder: $finder, container: $container, logger: $logger)->run();

		$this->assertSame(['moved' => 0, 'skipped' => 0, 'failed' => 2], $result);
	}//end testAFailingSaveIsCountedAsFailed()

	/**
	 * A mapping whose field list holds a non-array entry is not the shipped default.
	 */
	public function testAMappingWithAScalarFieldIsNotTheShippedDefault(): void {
		$form = $this->oldTicketForm();
		$form['mapping']['fields'][] = 'oops';
		$defaults = $this->defaults(
			finder: $this->createMock(WebFormFinder::class),
			container: $this->createMock(ContainerInterface::class),
			logger: $this->createMock(LoggerInterface::class)
		);

		$this->assertTrue($defaults->isShippedTicketDefault(form: $this->oldTicketForm(), key: 'website-contact'));
		$this->assertFalse($defaults->isShippedTicketDefault(form: $form, key: 'website-contact'));
	}//end testAMappingWithAScalarFieldIsNotTheShippedDefault()
}//end class
