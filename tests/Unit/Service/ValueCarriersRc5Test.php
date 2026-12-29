<?php

/**
 * The value carriers FormsAnswer, LogiusPost and AdapterAttempt hold what they are given and cannot be changed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude test of infrastructure value objects; the behaviour is specified on their callers
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use Error;
use OCA\Pipelinq\Listener\FormsAnswer;
use OCA\Pipelinq\Service\AdapterAttempt;
use OCA\Pipelinq\Service\LogiusPost;
use OCA\Pipelinq\Service\Social\SocialNetworkAdapter;
use OCA\Pipelinq\Service\Social\SocialPublishRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 */
#[CoversClass(\OCA\Pipelinq\Listener\FormsAnswer::class)]
#[CoversClass(\OCA\Pipelinq\Service\LogiusPost::class)]
#[CoversClass(\OCA\Pipelinq\Service\AdapterAttempt::class)]
class ValueCarriersRc5Test extends TestCase {

	/**
	 * A Forms answer keeps both ids as given.
	 */
	public function testAFormsAnswerCarriesItsFormAndSubmissionIds(): void {
		$answer = new FormsAnswer(formId: 12, submissionId: 340);

		$this->assertSame(12, $answer->formId);
		$this->assertSame(340, $answer->submissionId);
	}//end testAFormsAnswerCarriesItsFormAndSubmissionIds()

	/**
	 * A Forms answer cannot be changed after it is made.
	 */
	public function testAFormsAnswerCannotBeChanged(): void {
		$answer = new FormsAnswer(formId: 12, submissionId: 340);

		$this->expectException(Error::class);
		$answer->formId = 13;
	}//end testAFormsAnswerCannotBeChanged()

	/**
	 * A Logius post keeps its endpoint and body as given.
	 */
	public function testALogiusPostCarriesItsEndpointAndBody(): void {
		$post = new LogiusPost(endpoint: 'https://berichtenbox.example/messages', body: ['subject' => 'Hallo']);

		$this->assertSame('https://berichtenbox.example/messages', $post->endpoint);
		$this->assertSame(['subject' => 'Hallo'], $post->body);
	}//end testALogiusPostCarriesItsEndpointAndBody()

	/**
	 * A Logius post cannot be redirected after it is made.
	 */
	public function testALogiusPostCannotBeChanged(): void {
		$post = new LogiusPost(endpoint: 'https://berichtenbox.example/messages', body: []);

		$this->expectException(Error::class);
		$post->endpoint = 'https://elsewhere.example';
	}//end testALogiusPostCannotBeChanged()

	/**
	 * An adapter attempt keeps the very adapter and request it was given, and cannot be changed.
	 */
	public function testAnAdapterAttemptCarriesItsAdapterAndRequest(): void {
		$adapter = $this->createMock(SocialNetworkAdapter::class);
		$request = (new \ReflectionClass(SocialPublishRequest::class))->newInstanceWithoutConstructor();
		$attempt = new AdapterAttempt(adapter: $adapter, request: $request);

		$this->assertSame($adapter, $attempt->adapter);
		$this->assertSame($request, $attempt->request);

		$this->expectException(Error::class);
		$attempt->adapter = $this->createMock(SocialNetworkAdapter::class);
	}//end testAnAdapterAttemptCarriesItsAdapterAndRequest()
}//end class
