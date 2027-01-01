<?php

/**
 * Unit tests for what each pipelinq dashboard widget loads onto the page.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Dashboard
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-crm-dashboard-layout
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Dashboard;

use OCA\Pipelinq\Dashboard\AbstractPipelinqWidget;
use OCA\Pipelinq\Dashboard\CreateLeadWidget;
use OCA\Pipelinq\Dashboard\DealsOverviewWidget;
use OCA\Pipelinq\Dashboard\FindClientWidget;
use OCA\Pipelinq\Dashboard\MyLeadsWidget;
use OCA\Pipelinq\Dashboard\MyRequestsWidget;
use OCA\Pipelinq\Dashboard\OpenTasksWidget;
use OCA\Pipelinq\Dashboard\RecentActivitiesWidget;
use OCA\Pipelinq\Dashboard\StartRequestWidget;
use OCP\IL10N;
use OCP\L10N\IFactory;
use OCP\Util;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionProperty;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

if (class_exists(\OC::class) === false) {
	require_once __DIR__ . '/WidgetLoadRuntimeStub.php';
}

/**
 * Every widget loads only its own registrar entry and the widget styles; the
 * shared chunks and nextcloud-vue's stylesheet load when the widget is drawn.
 */
#[CoversClass(\OCA\Pipelinq\Dashboard\AbstractPipelinqWidget::class)]
#[CoversClass(\OCA\Pipelinq\Dashboard\CreateLeadWidget::class)]
#[CoversClass(\OCA\Pipelinq\Dashboard\DealsOverviewWidget::class)]
#[CoversClass(\OCA\Pipelinq\Dashboard\FindClientWidget::class)]
#[CoversClass(\OCA\Pipelinq\Dashboard\MyLeadsWidget::class)]
#[CoversClass(\OCA\Pipelinq\Dashboard\RecentActivitiesWidget::class)]
#[CoversClass(\OCA\Pipelinq\Dashboard\StartRequestWidget::class)]
#[UsesClass(\OCA\Pipelinq\Dashboard\MyRequestsWidget::class)]
#[UsesClass(\OCA\Pipelinq\Dashboard\OpenTasksWidget::class)]
class DashboardWidgetLoadTest extends TestCase {

	/**
	 * The `OCP\Util` static state saved before each test, restored after it.
	 *
	 * @var array<string, mixed>
	 */
	private array $savedUtilState = [];

	/**
	 * The `OC::$server` value saved before each test.
	 *
	 * @var mixed
	 */
	private mixed $savedServer = null;

	/**
	 * The `OC_Util::$styles` value saved before each test.
	 *
	 * @var mixed
	 */
	private mixed $savedStyles = null;

	/**
	 * Start every test with empty script lists and a container that answers the
	 * language lookup `Util::addScript()` makes for an app's translations.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		foreach (['scripts', 'scriptDeps', 'scriptsInit'] as $name) {
			$property = new ReflectionProperty(Util::class, $name);
			$this->savedUtilState[$name] = $property->getValue();
			$property->setValue(null, []);
		}

		$this->savedServer = \OC::$server;
		$this->savedStyles = \OC_Util::$styles;
		\OC_Util::$styles  = [];

		if ($this->savedServer === null) {
			$factory = $this->createMock(IFactory::class);
			$factory->method('findLanguage')->willReturnCallback(static fn (string $app = ''): string => $app === 'pipelinq' ? 'nl' : 'en');

			$container = $this->createMock(ContainerInterface::class);
			$container->method('get')->willReturnCallback(static fn (string $id) => $id === IFactory::class ? $factory : null);

			\OC::$server = $container;
		}
	}//end setUp()

	/**
	 * Put the saved runtime state back so no other test sees this one's scripts.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->savedUtilState as $name => $value) {
			(new ReflectionProperty(Util::class, $name))->setValue(null, $value);
		}

		\OC::$server      = $this->savedServer;
		\OC_Util::$styles = $this->savedStyles;
	}//end tearDown()

	/**
	 * Each widget class with the script entry it loads.
	 *
	 * @return array<string, array{class-string<AbstractPipelinqWidget>, string}>
	 */
	public static function widgets(): array {
		return [
			'create lead'       => [CreateLeadWidget::class, 'createLeadWidget'],
			'deals overview'    => [DealsOverviewWidget::class, 'dealsOverviewWidget'],
			'find client'       => [FindClientWidget::class, 'findClientWidget'],
			'my leads'          => [MyLeadsWidget::class, 'myLeadsWidget'],
			'my requests'       => [MyRequestsWidget::class, 'myRequestsWidget'],
			'open tasks'        => [OpenTasksWidget::class, 'openTasksWidget'],
			'recent activities' => [RecentActivitiesWidget::class, 'recentActivitiesWidget'],
			'start request'     => [StartRequestWidget::class, 'startRequestWidget'],
		];
	}//end widgets()

	/**
	 * The pipelinq scripts a load queued, without the translation entries.
	 *
	 * @return string[]
	 */
	private function queuedScripts(): array {
		$scripts = (new ReflectionProperty(Util::class, 'scripts'))->getValue();

		return array_values(
			array_filter(
				($scripts['pipelinq'] ?? []),
				static fn (string $path): bool => str_contains($path, '/js/')
			)
		);
	}//end queuedScripts()

	/**
	 * load() queues only the widget's own registrar, after core, plus the widget
	 * stylesheet: no shared chunk, no nextcloud-vue stylesheet and no pipelinq
	 * translation catalogue on a Dashboard that may not show the widget. The
	 * registrar loads the catalogue itself when the widget is drawn.
	 *
	 * @param string $class The widget class.
	 * @param string $entry The widget's script entry.
	 *
	 * @return void
	 */
	#[DataProvider('widgets')]
	public function testLoadQueuesOnlyTheWidgetEntry(string $class, string $entry): void {
		$widget = new $class($this->createMock(IL10N::class));

		$widget->load();

		$this->assertSame(
			['pipelinq/js/pipelinq-' . $entry . AbstractPipelinqWidget::SCRIPT_SUFFIX],
			$this->queuedScripts()
		);

		$scripts = (new ReflectionProperty(Util::class, 'scripts'))->getValue();
		$this->assertCount(expectedCount: 0, haystack: array_filter($scripts['pipelinq'], static fn (string $path): bool => str_contains($path, '/l10n/')));

		$deps = (new ReflectionProperty(Util::class, 'scriptDeps'))->getValue();
		$this->assertArrayHasKey('pipelinq', $deps);
		$this->assertSame(['core'], array_values($deps['pipelinq']->getDeps()));

		$this->assertSame(expected: ['pipelinq/css/dashboardWidgets'], actual: \OC_Util::$styles);
	}//end testLoadQueuesOnlyTheWidgetEntry()

	/**
	 * Two widgets on one page each queue their own entry.
	 *
	 * @return void
	 */
	public function testTwoWidgetsQueueBothEntries(): void {
		(new MyLeadsWidget($this->createMock(IL10N::class)))->load();
		(new DealsOverviewWidget($this->createMock(IL10N::class)))->load();

		$this->assertSame(
			[
				'pipelinq/js/pipelinq-myLeadsWidget' . AbstractPipelinqWidget::SCRIPT_SUFFIX,
				'pipelinq/js/pipelinq-dealsOverviewWidget' . AbstractPipelinqWidget::SCRIPT_SUFFIX,
			],
			$this->queuedScripts()
		);
		// Both widgets queue the one shared sheet. Nextcloud's own Util::addStyle() drops a repeat,
		// the test stand-in keeps it, so compare the sheets queued, not how often.
		$this->assertSame(
			['pipelinq/css/dashboardWidgets'],
			array_values(array_unique(\OC_Util::$styles))
		);
	}//end testTwoWidgetsQueueBothEntries()
}//end class
