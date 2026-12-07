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
			$l10n = $this->createMock(originalClassName: IL10N::class);
			$l10n->method(constraint: 't')->willReturnArgument(argumentIndex: 0);
		}

		$privilege = $this->createMock(originalClassName: CrmPrivilegeCheck::class);
		$privilege->method(constraint: 'refusal')->willReturn(value: $refusal);

		return new CrmFiguresWidget(l10n: $l10n, privilege: $privilege);
	}//end widget()

	/**
	 * The widget reports its own id, translated title, order and the shared icon.
	 *
	 * @return void
	 */
	public function testMetadata(): void {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->expects($this->once())->method(constraint: 't')->with('CRM figures')->willReturn(value: 'CRM-cijfers');

		$widget = $this->widget(refusal: null, l10n: $l10n);

		$this->assertInstanceOf(expected: AbstractPipelinqWidget::class, actual: $widget);
		$this->assertSame(expected: 'pipelinq_crm_figures_widget', actual: $widget->getId());
		$this->assertSame(expected: 'CRM-cijfers', actual: $widget->getTitle());
		$this->assertSame(expected: 18, actual: $widget->getOrder());
		$this->assertSame(expected: 'icon-pipelinq-widget', actual: $widget->getIconClass());
	}//end testMetadata()

	/**
	 * A user with CRM privilege is offered the widget.
	 *
	 * @return void
	 */
	public function testAPrivilegedUserIsOfferedTheWidget(): void {
		$widget = $this->widget(refusal: null);

		$this->assertInstanceOf(expected: IConditionalWidget::class, actual: $widget);
		$this->assertTrue(condition: $widget->isEnabled());
	}//end testAPrivilegedUserIsOfferedTheWidget()

	/**
	 * A user the analytics endpoints refuse is not offered the widget.
	 *
	 * @return void
	 */
	public function testAUserWithoutPrivilegeIsNotOfferedTheWidget(): void {
		$forbidden       = new JSONResponse(data: ['error' => 'Forbidden'], statusCode: 403);
		$unauthenticated = new JSONResponse(data: ['error' => 'Authentication required'], statusCode: 401);

		$this->assertFalse(condition: $this->widget(refusal: $forbidden)->isEnabled());
		$this->assertFalse(condition: $this->widget(refusal: $unauthenticated)->isEnabled());
	}//end testAUserWithoutPrivilegeIsNotOfferedTheWidget()

	/**
	 * The widget loads its own built registrar.
	 *
	 * @return void
	 */
	public function testScriptEntryIsABuiltBundle(): void {
		$widget = $this->widget(refusal: null);
		$entry  = (new ReflectionMethod(objectOrMethod: $widget, method: 'scriptEntry'))->invoke(object: $widget);

		$this->assertSame(expected: 'crmFiguresWidget', actual: $entry);

		$root = dirname(path: __DIR__, levels: 3);
		$this->assertFileExists(filename: $root . '/src/' . $entry . '.js');
		$this->assertStringContainsString(
			needle: "filename: appId + '-" . $entry . AbstractPipelinqWidget::SCRIPT_SUFFIX . ".js'",
			haystack: (string)file_get_contents(filename: $root . '/webpack.config.js')
		);
	}//end testScriptEntryIsABuiltBundle()
}//end class
