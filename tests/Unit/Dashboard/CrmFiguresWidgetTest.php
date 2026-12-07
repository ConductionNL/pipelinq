<?php

/**
 * Unit tests for the CRM figures dashboard widget.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Dashboard
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-shows-the-crm-figures-to-whoever-may-see-them
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Dashboard;

use OCA\Pipelinq\Dashboard\AbstractPipelinqWidget;
use OCA\Pipelinq\Dashboard\CrmFiguresWidget;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Dashboard\IConditionalWidget;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The CRM figures widget: its metadata, its script, and that only a user with
 * CRM privilege is offered it.
 */
class CrmFiguresWidgetTest extends TestCase {

	/**
	 * The widget with a privilege check that answers the given refusal.
	 *
	 * @param JSONResponse|null $refusal The refusal, or null for a privileged user.
	 * @param IL10N|null        $l10n    The translator, a pass-through by default.
	 *
	 * @return CrmFiguresWidget
	 */
	private function widget(?JSONResponse $refusal, ?IL10N $l10n=null): CrmFiguresWidget {
		if ($l10n === null) {
			$l10n = $this->createMock(IL10N::class);
			$l10n->method('t')->willReturnArgument(0);
		}

		$privilege = $this->createMock(CrmPrivilegeCheck::class);
		$privilege->method('refusal')->willReturn($refusal);

		return new CrmFiguresWidget($l10n, $privilege);
	}//end widget()

	/**
	 * The widget reports its own id, translated title, order and the shared icon.
	 *
	 * @return void
	 */
	public function testMetadata(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->expects($this->once())->method('t')->with('CRM figures')->willReturn('CRM-cijfers');

		$widget = $this->widget(null, $l10n);

		$this->assertInstanceOf(AbstractPipelinqWidget::class, $widget);
		$this->assertSame('pipelinq_crm_figures_widget', $widget->getId());
		$this->assertSame('CRM-cijfers', $widget->getTitle());
		$this->assertSame(18, $widget->getOrder());
		$this->assertSame('icon-pipelinq-widget', $widget->getIconClass());
	}//end testMetadata()

	/**
	 * A user with CRM privilege is offered the widget.
	 *
	 * @return void
	 */
	public function testAPrivilegedUserIsOfferedTheWidget(): void {
		$widget = $this->widget(null);

		$this->assertInstanceOf(IConditionalWidget::class, $widget);
		$this->assertTrue($widget->isEnabled());
	}//end testAPrivilegedUserIsOfferedTheWidget()

	/**
	 * A user the analytics endpoints refuse is not offered the widget.
	 *
	 * @return void
	 */
	public function testAUserWithoutPrivilegeIsNotOfferedTheWidget(): void {
		$this->assertFalse($this->widget(new JSONResponse(['error' => 'Forbidden'], 403))->isEnabled());
		$this->assertFalse($this->widget(new JSONResponse(['error' => 'Authentication required'], 401))->isEnabled());
	}//end testAUserWithoutPrivilegeIsNotOfferedTheWidget()

	/**
	 * The widget loads its own built registrar.
	 *
	 * @return void
	 */
	public function testScriptEntryIsABuiltBundle(): void {
		$widget = $this->widget(null);
		$entry  = (new ReflectionMethod($widget, 'scriptEntry'))->invoke($widget);

		$this->assertSame('crmFiguresWidget', $entry);

		$root = dirname(__DIR__, 3);
		$this->assertFileExists($root . '/src/' . $entry . '.js');
		$this->assertStringContainsString(
			"filename: appId + '-" . $entry . AbstractPipelinqWidget::SCRIPT_SUFFIX . ".js'",
			(string)file_get_contents($root . '/webpack.config.js')
		);
	}//end testScriptEntryIsABuiltBundle()
}//end class
