<?php

/**
 * Unit tests for ExportActionResponse.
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

use OCA\Pipelinq\Controller\ExportActionResponse;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * What an export endpoint answers for a result and for each kind of failure.
 */
class ExportActionResponsePr6015Test extends TestCase
{

    /**
     * Build the responder around a logger mock.
     *
     * @param LoggerInterface $logger The logger.
     *
     * @return ExportActionResponse
     */
    private function responder(LoggerInterface $logger): ExportActionResponse
    {
        $l10n = $this->createMock(IL10N::class);
        $l10n->method('t')->willReturnArgument(0);

        return new ExportActionResponse($l10n, $logger);
    }//end responder()

    /**
     * A result is answered as 200 with the action's data.
     *
     * @return void
     */
    public function testResultIsAnsweredAsIs(): void
    {
        $response = $this->responder($this->createMock(LoggerInterface::class))
            ->respond(static fn () => ['rows' => 3], 'ExportController::run');

        $this->assertSame(200, $response->getStatus());
        $this->assertSame(['rows' => 3], $response->getData());
    }//end testResultIsAnsweredAsIs()

    /**
     * The OCS exceptions map to 404, 403 and 422 with their message, unlogged.
     *
     * @return void
     */
    public function testOcsExceptionsMapToTheirStatus(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('error');
        $responder = $this->responder($logger);

        $cases = [
            [new OCSNotFoundException('no such sink'), 404],
            [new OCSForbiddenException('not yours'), 403],
            [new OCSBadRequestException('bad schedule'), 422],
        ];
        foreach ($cases as [$failure, $status]) {
            $response = $responder->respond(
                static function () use ($failure): never {
                    throw $failure;
                },
                'ExportController::run'
            );
            $this->assertSame($status, $response->getStatus());
            $this->assertSame(['error' => $failure->getMessage()], $response->getData());
        }
    }//end testOcsExceptionsMapToTheirStatus()

    /**
     * Any other failure is logged and answered as a generic 500 that hides the message.
     *
     * @return void
     */
    public function testUnexpectedFailureIsLoggedAndGeneric(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')->with(
            'ExportController::run failed',
            ['exception' => 'secret db detail']
        );

        $response = $this->responder($logger)->respond(
            static function (): never {
                throw new RuntimeException('secret db detail');
            },
            'ExportController::run'
        );

        $this->assertSame(500, $response->getStatus());
        $this->assertSame(['error' => 'An unexpected error occurred'], $response->getData());
    }//end testUnexpectedFailureIsLoggedAndGeneric()
}//end class
