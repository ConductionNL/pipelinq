<?php

/**
 * Unit tests for the CaseAnswerForRequest trait: the answer a requester sees when their request
 * became a case, with the case number and handler when the case names them.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Handover
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Support trait of the request-to-case handover, the handover specs carry the scenarios.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Handover;

use OCA\Pipelinq\Service\Handover\CaseAnswerForRequest;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The answer the handover writes on the request.
 */
class CaseAnswerForRequestTest extends TestCase {

	/**
	 * A host whose object service returns the given case, or is absent.
	 *
	 * @param object|null $objectService What objectService() returns.
	 *
	 * @return object The host.
	 */
	private function host(?object $objectService): object {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters)
		);

		return new class ($l10n, $objectService) {
			use CaseAnswerForRequest {
				withCaseAnswer as private traitAnswer;
			}

			public function __construct(private IL10N $l10n, private ?object $service) {
			}

			private function objectService(): ?object {
				return $this->service;
			}

			private function toArray(mixed $value): array {
				return (array)$value;
			}

			public function answer(array $request, string $caseUuid): array {
				return $this->traitAnswer(request: $request, caseUuid: $caseUuid);
			}
		};
	}

	/**
	 * An object service that finds one case by id.
	 *
	 * @param array<string, mixed>|null $case The case, or null when nothing is found.
	 *
	 * @return object The service.
	 */
	private function finding(?array $case): object {
		return new class ($case) {
			public array $ids = [];

			public function __construct(private ?array $case) {
			}

			public function find(string $id): ?array {
				$this->ids[] = $id;
				return $this->case;
			}
		};
	}

	/**
	 * A case with a number and a handler names both, and the answer is added to the earlier ones.
	 *
	 * @return void
	 */
	public function testTheAnswerNamesTheCaseNumberAndHandler(): void {
		$service = $this->finding(case: ['identifier' => 'ZAAK-42', 'caseNumber' => 'other', 'assigneeName' => 'Jan']);
		$request = $this->host(objectService: $service)->answer(
			request: ['title' => 'Permit', 'portalAnswers' => ['first' => ['message' => 'Received']]],
			caseUuid: 'case-1'
		);

		$expected = 'Your request is now case ZAAK-42. You can follow it on your personal page. Jan handles the case.';
		$this->assertSame(['case-1'], $service->ids);
		$this->assertSame('Permit', $request['title']);
		$this->assertSame($expected, $request['customerMessage']);
		$this->assertCount(2, $request['portalAnswers']);
		$this->assertSame([0, 1], array_keys($request['portalAnswers']));
		$this->assertSame(['message' => 'Received'], $request['portalAnswers'][0]);
		$this->assertSame($expected, $request['portalAnswers'][1]['message']);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $request['portalAnswers'][1]['createdAt']);
	}

	/**
	 * The number falls back to caseNumber then reference, the handler to handlerName.
	 *
	 * @return void
	 */
	public function testTheNumberAndHandlerFallBack(): void {
		$byCaseNumber = $this->host(objectService: $this->finding(case: ['caseNumber' => 'C-7', 'handlerName' => 'Piet']))
			->answer(request: [], caseUuid: 'c');
		$this->assertSame(
			'Your request is now case C-7. You can follow it on your personal page. Piet handles the case.',
			$byCaseNumber['customerMessage']
		);

		$byReference = $this->host(objectService: $this->finding(case: ['reference' => 'R-9']))
			->answer(request: [], caseUuid: 'c');
		$this->assertSame('Your request is now case R-9. You can follow it on your personal page.', $byReference['customerMessage']);
	}

	/**
	 * Without a readable case the answer says only that the request is a case.
	 *
	 * @return void
	 */
	public function testWithoutACaseTheAnswerIsGeneric(): void {
		$generic = 'Your request is now a case. You can follow it on your personal page.';
		$failing = new class () {
			public function find(string $id): ?array {
				throw new RuntimeException('down');
			}
		};

		$cases = [
			'no object service' => [null, 'c'],
			'no case id'        => [$this->finding(case: ['identifier' => 'X']), ''],
			'case not found'    => [$this->finding(case: null), 'c'],
			'find fails'        => [$failing, 'c'],
		];
		foreach ($cases as $label => [$service, $caseUuid]) {
			$request = $this->host(objectService: $service)->answer(request: ['portalAnswers' => 'not a list'], caseUuid: $caseUuid);
			$this->assertSame($generic, $request['customerMessage'], $label);
			$this->assertCount(1, $request['portalAnswers'], $label);
			$this->assertSame($generic, $request['portalAnswers'][0]['message'], $label);
		}
	}
}
