<?php

/**
 * Unit tests for LogiusOutboundValidator.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/berichtenbox/spec.md#REQ-BBK-010
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\LogiusOutboundValidator;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * An outbound message needs a short subject, a well-formed XHTML body and allowed attachments.
 */
class LogiusOutboundValidatorTest extends TestCase {

	/**
	 * A message with a subject, an XHTML body and a small PDF passes.
	 *
	 * @return void
	 */
	public function testAWellFormedMessagePasses(): void {
		$message = ['subject' => 'Hello', 'body' => '<p>Hi</p>', 'attachments' => [['mime' => 'application/pdf', 'sizeBytes' => 10]]];
		(new LogiusOutboundValidator())->validate(message: $message);

		$this->addToAssertionCount(count: 1);
	}

	/**
	 * Each rule refuses with its own reason.
	 *
	 * @return void
	 */
	public function testEachRuleRefusesItsOwnFault(): void {
		$validator = new LogiusOutboundValidator();
		$cases = [
			'subject must be' => ['subject' => '', 'body' => '<p>x</p>'],
			'body must be non-empty' => ['subject' => 's', 'body' => ''],
			'not valid XHTML' => ['subject' => 's', 'body' => '<p>open'],
			'attachments must be an array' => ['subject' => 's', 'body' => '<p>x</p>', 'attachments' => 'file.pdf'],
			'mime must be' => ['subject' => 's', 'body' => '<p>x</p>', 'attachments' => [['mime' => 'text/plain', 'sizeBytes' => 1]]],
			'exceeds 25 MB' => ['subject' => 's', 'body' => '<p>x</p>', 'attachments' => [['mime' => 'application/pdf', 'sizeBytes' => (26 * 1024 * 1024)]]],
		];

		foreach ($cases as $reason => $message) {
			try {
				$validator->validate(message: $message);
				$this->fail(message: 'Expected a refusal for: ' . $reason);
			} catch (RuntimeException $e) {
				$this->assertStringContainsString(needle: $reason, haystack: $e->getMessage());
			}
		}
	}
}
