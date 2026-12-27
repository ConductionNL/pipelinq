<?php

/**
 * Unit tests for the Create Lead and My requests dashboard widgets.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Dashboard
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Dashboard;

use OCA\Pipelinq\Dashboard\AbstractPipelinqWidget;
use OCA\Pipelinq\Dashboard\CreateLeadWidget;
use OCA\Pipelinq\Dashboard\MyRequestsWidget;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * What the widgets announce to the Nextcloud Dashboard.
 */
class PipelinqWidgetsTest extends TestCase
{

    /**
     * An IL10N whose t() marks what it translated.
     *
     * @return IL10N
     */
    private function l10n(): IL10N
    {
        $l10n = $this->createMock(IL10N::class);
        $l10n->method('t')->willReturnCallback(static fn (string $text): string => 'nl:'.$text);

        return $l10n;
    }//end l10n()

    /**
     * The widgets, each with its expected id, title, order and script entry.
     *
     * @return array<string, array{class-string<AbstractPipelinqWidget>, string, string, int, string}>
     */
    public static function widgetProvider(): array
    {
        return [
            'create lead' => [CreateLeadWidget::class, 'pipelinq_create_lead_widget', 'Create Lead', 15, 'createLeadWidget'],
            'my requests' => [MyRequestsWidget::class, 'pipelinq_my_requests_widget', 'My requests', 16, 'myRequestsWidget'],
        ];
    }//end widgetProvider()

    /**
     * Each widget has its own id, a translated title, its order and its script entry.
     *
     * @param string $class The widget class.
     * @param string $id    The expected id.
     * @param string $title The expected untranslated title.
     * @param int    $order The expected order.
     * @param string $entry The expected script entry.
     *
     * @return void
     */
    #[DataProvider('widgetProvider')]
    public function testWidgetAnnouncesItself(string $class, string $id, string $title, int $order, string $entry): void
    {
        $widget = new $class($this->l10n());

        $this->assertSame($id, $widget->getId());
        $this->assertSame('nl:'.$title, $widget->getTitle());
        $this->assertSame($order, $widget->getOrder());
        $this->assertSame($entry, (new ReflectionMethod($widget, 'scriptEntry'))->invoke($widget));
    }//end testWidgetAnnouncesItself()

    /**
     * The shared base gives every widget the pipelinq icon and no header link.
     *
     * @return void
     */
    public function testSharedIconAndNoHeaderUrl(): void
    {
        foreach (self::widgetProvider() as [$class]) {
            $widget = new $class($this->l10n());
            $this->assertSame('icon-pipelinq-widget', $widget->getIconClass());
            $this->assertNull($widget->getUrl());
        }
    }//end testSharedIconAndNoHeaderUrl()

    /**
     * The registrar's file name holds "l10n", which keeps core from adding the whole catalogue.
     *
     * @return void
     */
    public function testScriptSuffixKeepsTheCatalogueOffTheDashboard(): void
    {
        $this->assertStringContainsString('l10n', AbstractPipelinqWidget::SCRIPT_SUFFIX);
    }//end testScriptSuffixKeepsTheCatalogueOffTheDashboard()

    /**
     * Widget ids and orders are unique, so neither widget hides the other.
     *
     * @return void
     */
    public function testIdsAndOrdersAreUnique(): void
    {
        $ids    = [];
        $orders = [];
        foreach (self::widgetProvider() as [$class]) {
            $widget   = new $class($this->l10n());
            $ids[]    = $widget->getId();
            $orders[] = $widget->getOrder();
        }

        $this->assertCount(2, array_unique($ids));
        $this->assertCount(2, array_unique($orders));
    }//end testIdsAndOrdersAreUnique()
}//end class
