<?php

/**
 * Unit tests for MailAddInPageController.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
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

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\MailAddInPageController;
use OCA\Pipelinq\Service\MailAddIn\AddInManifest;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Services\IInitialState;
use OCP\IRequest;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * The Outlook add-in's public pages: its manifest and the pane Outlook frames.
 */
class MailAddInPageControllerTest extends TestCase
{

    /**
     * Build the controller.
     *
     * @param AddInManifest $addIn   The manifest.
     * @param IInitialState $state   The initial state.
     * @param IURLGenerator $urls    The URL generator.
     *
     * @return MailAddInPageController
     */
    private function controller(AddInManifest $addIn, IInitialState $state, IURLGenerator $urls): MailAddInPageController
    {
        return new MailAddInPageController($this->createMock(IRequest::class), $addIn, $state, $urls);
    }//end controller()

    /**
     * The manifest is served as inline XML under a fixed file name.
     *
     * @return void
     */
    public function testManifestIsInlineXml(): void
    {
        $addIn = $this->createMock(AddInManifest::class);
        $addIn->method('xml')->willReturn('<OfficeApp/>');

        $response = $this->controller($addIn, $this->createMock(IInitialState::class), $this->createMock(IURLGenerator::class))
            ->manifest();

        $this->assertSame(200, $response->getStatus());
        $this->assertSame('<OfficeApp/>', $response->getData());
        // getHeaders() needs a booted server for the request id, so read the property.
        $property = new ReflectionProperty(Response::class, 'headers');
        $headers  = $property->getValue($response);
        $this->assertSame('application/xml; charset=utf-8', $headers['Content-Type']);
        $this->assertSame('inline; filename="pipelinq-outlook-add-in.xml"', $headers['Content-Disposition']);
    }//end testManifestIsInlineXml()

    /**
     * The pane is handed the URLs it calls and may only be framed by the Outlook hosts.
     *
     * @return void
     */
    public function testTaskpaneGetsItsUrlsAndAFramingPolicy(): void
    {
        $urls = $this->createMock(IURLGenerator::class);
        $urls->method('linkToRouteAbsolute')->willReturnCallback(
            static fn (string $route, array $args = []): string => 'https://nc.example/'.$route.($args === [] ? '' : '?'.http_build_query($args))
        );
        $state = $this->createMock(IInitialState::class);
        $state->expects($this->once())->method('provideInitialState')->with(
            'mail-add-in',
            [
                'loginFlowUrl' => 'https://nc.example/core.ClientFlowLoginV2.init',
                'lookupUrl'    => 'https://nc.example/pipelinq.mailAddIn.lookup',
                'contactUrl'   => 'https://nc.example/pipelinq.mailAddIn.contact',
                'logUrl'       => 'https://nc.example/pipelinq.mailAddIn.log',
                'appUrl'       => 'https://nc.example/pipelinq.dashboard.page?path=',
            ]
        );

        $response = $this->controller($this->createMock(AddInManifest::class), $state, $urls)->taskpane();

        $this->assertSame('mail-add-in', $response->getTemplateName());
        $policy = $response->getContentSecurityPolicy();
        $built = $policy->buildPolicy();
        $this->assertStringContainsString(AddInManifest::OFFICE_JS_HOST, $built);
        foreach (AddInManifest::FRAME_HOSTS as $host) {
            $this->assertStringContainsString($host, $built);
        }

        $this->assertStringContainsString('frame-ancestors', $built);
    }//end testTaskpaneGetsItsUrlsAndAFramingPolicy()
}//end class
