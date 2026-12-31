<?php

/**
 * Unit tests for the CaseAnswerForRequest trait.
 *
 * Covers the answer a handoff appends to a request: the case number and handler
 * named when the case has them, the request's earlier answers kept, and a case
 * that cannot be found leaving a plain answer.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Handover
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude unit test of shared plumbing, no spec surface of its own.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Handover;

use OCA\Pipelinq\Service\Handover\CaseAnswerForRequest;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversNothing]
class CaseAnswerForRequestTest extends TestCase
{
    private const PLAIN = 'Your request is now a case. You can follow it on your personal page.';

    /**
     * A host holding the trait, with a fake case store and a translator that fills %1$s.
     *
     * @param array|null $case     The case the store returns, or null for none.
     * @param bool       $throws   Whether the lookup throws.
     * @param bool       $noStore  Whether the host has no object service.
     *
     * @return object The host, with answer() exposing withCaseAnswer().
     */
    private function host(?array $case, bool $throws = false, bool $noStore = false): object
    {
        $l10n = new class {
            public function t(string $text, array $params = []): string
            {
                return vsprintf($text, $params);
            }
        };

        $store = new class ($case, $throws) {
            public function __construct(private ?array $case, private bool $throws)
            {
            }

            public function find(string $id): ?array
            {
                if ($this->throws === true) {
                    throw new RuntimeException('gone');
                }

                return $this->case;
            }
        };

        return new class ($l10n, $store, $noStore) {
            use CaseAnswerForRequest;

            public function __construct(public object $l10n, private object $store, private bool $noStore)
            {
            }

            public function objectService(): ?object
            {
                return ($this->noStore === true) ? null : $this->store;
            }

            public function toArray(mixed $value): array
            {
                return (array) $value;
            }

            public function answer(array $request, string $uuid): array
            {
                return $this->withCaseAnswer($request, $uuid);
            }
        };
    }

    public function testTheAnswerNamesTheCaseNumberAndTheHandler(): void
    {
        $host = $this->host(['identifier' => 'Z-2026-1', 'assigneeName' => 'Sam']);

        $result = $host->answer(['id' => 'r1'], 'case-1');

        $expected = 'Your request is now case Z-2026-1. You can follow it on your personal page. Sam handles the case.';
        $this->assertSame($expected, $result['customerMessage']);
        $this->assertSame($expected, $result['portalAnswers'][0]['message']);
        $this->assertSame('r1', $result['id']);
    }

    public function testTheNumberFallsBackFromIdentifierToCaseNumberToReference(): void
    {
        $this->assertStringContainsString('case N-1.', $this->host(['caseNumber' => 'N-1'])->answer([], 'c')['customerMessage']);
        $this->assertStringContainsString('case R-1.', $this->host(['reference' => 'R-1'])->answer([], 'c')['customerMessage']);
    }

    public function testTheHandlerFallsBackFromAssigneeNameToHandlerName(): void
    {
        $result = $this->host(['identifier' => 'Z-1', 'handlerName' => 'Kim'])->answer([], 'c');

        $this->assertStringEndsWith('Kim handles the case.', $result['customerMessage']);
    }

    public function testACaseWithoutANumberGetsThePlainAnswer(): void
    {
        $result = $this->host(['assigneeName' => ''])->answer([], 'c');

        $this->assertSame(self::PLAIN, $result['customerMessage']);
    }

    public function testACaseThatCannotBeFoundGetsThePlainAnswer(): void
    {
        $this->assertSame(self::PLAIN, $this->host(null)->answer([], 'c')['customerMessage']);
        $this->assertSame(self::PLAIN, $this->host(['identifier' => 'X'], throws: true)->answer([], 'c')['customerMessage']);
        $this->assertSame(self::PLAIN, $this->host(['identifier' => 'X'], noStore: true)->answer([], 'c')['customerMessage']);
    }

    public function testAnEmptyCaseIdLooksNothingUp(): void
    {
        $this->assertSame(self::PLAIN, $this->host(['identifier' => 'X'])->answer([], '')['customerMessage']);
    }

    public function testEarlierAnswersAreKeptAndTheNewOneIsLast(): void
    {
        $request = ['portalAnswers' => [5 => ['message' => 'earlier', 'createdAt' => '2026-01-01T00:00:00Z']]];

        $result = $this->host(['identifier' => 'Z-1'])->answer($request, 'c');

        $this->assertCount(2, $result['portalAnswers']);
        $this->assertSame('earlier', $result['portalAnswers'][0]['message']);
        $this->assertSame($result['customerMessage'], $result['portalAnswers'][1]['message']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $result['portalAnswers'][1]['createdAt']);
    }

    public function testAnswersThatAreNotAListAreReplaced(): void
    {
        $result = $this->host(['identifier' => 'Z-1'])->answer(['portalAnswers' => 'oops'], 'c');

        $this->assertCount(1, $result['portalAnswers']);
    }
}
