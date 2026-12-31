<?php

/**
 * Unit tests for WebFormIntakeService.
 *
 * The forms are read through the real WebFormFinder over an in-memory store;
 * the submit goes to a fake with OpenRegister FormSubmitService's signature
 * that records what it was handed. The seed forms are the real ones from
 * lib/Settings/register.d/26-web-form.json, so the tests exercise what ships.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\WebForm
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/website-enquiry-intake/spec.md#requirement-a-website-form-submits-into-the-destination-it-names
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\WebForm;

use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\SystemServiceAccount;
use OCA\Pipelinq\Service\WebForm\WebFormFinder;
use OCA\Pipelinq\Service\WebForm\WebFormIntakeService;
use OCA\Pipelinq\Service\WebForm\WebFormSubmitException;
use OCA\Pipelinq\Service\WebForm\SubmissionTouchRecorder;
use OCA\Pipelinq\Service\WebForm\SubmitFollowUps;
use OCA\Pipelinq\Service\WebForm\WebFormSubmissionCount;
use OCA\Pipelinq\Service\CampaignLinkDecorator;
use OCA\Pipelinq\Service\CampaignService;
use OCA\Pipelinq\Service\TouchpointService;
use OCA\Pipelinq\Tests\Unit\Support\InMemoryListObjectStore;
use OCA\Pipelinq\Tests\Unit\Service\WebForm\Fakes\FakeContainer;
use OCA\Pipelinq\Tests\Unit\Service\WebForm\Fakes\FakeFormSubmitService;
use OCA\Pipelinq\Tests\Unit\Service\WebForm\Fakes\FakeObjectStore;
use OCA\Pipelinq\Tests\Unit\Service\WebForm\Fakes\ObjectServiceContract;
use OCA\Pipelinq\Tests\Unit\Service\WebForm\Fakes\FakeRefusal;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

require_once __DIR__ . '/../../Support/InMemoryListObjectStore.php';

/**
 * A submit creates the object its form names, or is refused, and never writes an enquiry.
 */
class WebFormIntakeServiceTest extends TestCase {

	use ObjectServiceContract;

	/**
	 * The webForm schema id in this test's app config.
	 */
	private const FORM_SCHEMA = '40';

	/**
	 * The submit fake of the last built service.
	 *
	 * @var FakeFormSubmitService
	 */
	private FakeFormSubmitService $submitter;

	/**
	 * The store of the last built service.
	 *
	 * @var FakeObjectStore
	 */
	private FakeObjectStore $store;

	/**
	 * The system account the service writes as.
	 *
	 * @var IUser
	 */
	private IUser $systemUser;

	/**
	 * The session's active user, as the fake session sees it.
	 *
	 * @var IUser|null
	 */
	private ?IUser $activeUser = null;

	/**
	 * The seed forms that ship, plus a lead form, as stored rows.
	 *
	 * @return array<int, array<string, mixed>> The forms.
	 */
	public static function shippedForms(): array {
		$fragment = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../../lib/Settings/register.d/26-web-form.json'),
			true
		);
		$forms = [];
		foreach ($fragment['components']['objects'] as $index => $object) {
			$self = $object['@self'];
			unset($object['@self']);
			$object['@self'] = ['id' => 'form-' . $index, 'slug' => $self['slug']];
			$forms[] = $object;
		}

		$forms[] = [
			'@self' => ['id' => 'form-lead'],
			'title' => 'Partner programme',
			'key' => 'partner-programme',
			'status' => 'published',
			'destination' => ['register' => 'pipelinq', 'schema' => 'lead'],
			'mapping' => [
				'fields' => [
					['field' => 'title', 'property' => 'title', 'type' => 'text'],
					['field' => 'message', 'property' => 'message', 'type' => 'textarea'],
				],
				'fixed' => ['source' => 'website'],
			],
		];
		$forms[] = [
			'@self' => ['id' => 'form-draft'],
			'title' => 'Half made',
			'key' => 'half-made',
			'status' => 'draft',
			'destination' => ['register' => 'pipelinq', 'schema' => 'ticket'],
		];

		return $forms;
	}//end shippedForms()

	/**
	 * The service over the shipped forms.
	 *
	 * @param \Throwable|null               $throw   What the submit throws, when set.
	 * @param SubmissionTouchRecorder|null $touches Records the submit's campaign touch, when set.
	 * @param WebFormSubmissionCount|null  $counts  Counts the form's submits, when set.
	 *
	 * @return WebFormIntakeService The service.
	 */
	private function service(
		?\Throwable $throw = null,
		?SubmissionTouchRecorder $touches = null,
		?WebFormSubmissionCount $counts = null
	): WebFormIntakeService {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ['register' => '20', 'webForm_schema' => self::FORM_SCHEMA][$key] ?? $default
		);
		$this->store = new FakeObjectStore(rows: [self::FORM_SCHEMA => self::shippedForms()]);
		$this->submitter = new FakeFormSubmitService(throw: $throw);
		$container = new FakeContainer(
			services: [
				'OCA\OpenRegister\Service\Form\FormSubmitService' => $this->submitter,
			]
		);

		$this->systemUser = $this->createMock(IUser::class);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn($this->systemUser);
		$this->activeUser = null;
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturnCallback(fn (): ?IUser => $this->activeUser);
		$session->method('setVolatileActiveUser')->willReturnCallback(function (?IUser $user): void {
			$this->activeUser = $user;
		});
		$this->submitter->activeUser = fn (): ?IUser => $this->activeUser;
		$account = new SystemServiceAccount(userManager: $users, userSession: $session, random: $this->createMock(originalClassName: ISecureRandom::class));

		return new WebFormIntakeService(
			new WebFormFinder($config, $this->contractOver($this->store), registerResolver: new RegisterResolverService(appConfig: $config)),
			$container,
			$account,
			$this->createMock(LoggerInterface::class),
			new SubmitFollowUps(logger: $this->createMock(originalClassName: LoggerInterface::class), touches: $touches, counts: $counts)
		);
	}//end service()

	/**
	 * The support form creates a ticket with channel website, and answers with its reference.
	 *
	 * @return void
	 */
	public function testSupportFormCreatesATicket(): void {
		$answer = $this->service()->submitByKey(
			key: 'website-support',
			payload: ['title' => 'Login broken', 'message' => 'I cannot log in.', 'contactEmail' => 'jane@example.com', 'source' => 'website-support']
		);

		$this->assertSame('TICKET-1', $answer['reference']);
		$this->assertSame('2026-10-11T09:00:00+00:00', $answer['receivedAt']);
		$this->assertCount(1, $this->submitter->calls);
		$call = $this->submitter->calls[0];
		$this->assertSame(expected: ['ticket'], actual: array_column(array: $call['writes'], column_key: 'schema'), message: 'Only a ticket is written: no enquiry object');
		$this->assertSame('website', $call['writes'][0]['mapping']['fixed']['channel']);
		$this->assertSame('request', $call['writes'][0]['mapping']['fixed']['ticketType']);
		$this->assertSame('jane@example.com', $call['payload']['contactEmail']);
		$this->assertSame('pipelinq-web-form:form-0', $call['scope']);
		$this->assertTrue($call['subject'] === $this->systemUser, 'The submit is written as pipelinq\'s system account');
		// OpenRegister asks its create permission of the session user: the anonymous visitor's
		// submit runs with the system account active, and nobody is left signed in afterwards.
		$this->assertTrue(condition: $call['activeUser'] === $this->systemUser, message: 'The submit runs with the system account active');
		$this->assertNull(actual: $this->activeUser);
	}//end testSupportFormCreatesATicket()

	/**
	 * No enquiry is written: the only write is the one submit, into the form's destination.
	 *
	 * @return void
	 */
	public function testNoEnquiryIsWritten(): void {
		$this->service()->submitByKey(key: 'website-contact', payload: ['message' => 'Hello']);

		foreach ($this->submitter->calls as $call) {
			foreach ($call['writes'] as $write) {
				$this->assertNotSame('enquiry', $write['schema']);
			}
		}

		$this->assertSame([], $this->store->deleted);
	}//end testNoEnquiryIsWritten()

	/**
	 * A form whose destination is lead creates a lead, and nothing else.
	 *
	 * @return void
	 */
	public function testLeadFormCreatesALead(): void {
		$answer = $this->service()->submitByKey(key: 'partner-programme', payload: ['title' => 'Reseller', 'message' => 'We want to resell.']);

		$this->assertSame('LEAD-1', $answer['reference']);
		$this->assertCount(1, $this->submitter->calls);
		$this->assertSame(['lead'], array_column($this->submitter->calls[0]['writes'], 'schema'));
	}//end testLeadFormCreatesALead()

	/**
	 * A demo access request is one lead: the person, the organisation and the reason ride on it, the source and
	 * the demo are fixed, and the Idempotency-Key of a server-side submit reaches OpenRegister.
	 *
	 * @spec openspec/changes/demo-access-website-form/specs/website-enquiry-intake/spec.md#requirement-a-demo-access-request-becomes-a-lead
	 *
	 * @return void
	 */
	public function testADemoAccessRequestCreatesALead(): void {
		$answer = $this->service()->submitByKey(
			key: 'demo-access',
			payload: [
				'contactName' => 'Sanne de Wit',
				'contactEmail' => 'sanne@zuiddrecht.example',
				'organisation' => 'Gemeente Zuiddrecht',
				'role' => 'Teamleider KCC',
				'message' => 'We willen de demo met onze eigen collega\'s bekijken.',
			],
			idempotencyKey: 'demo-key-1'
		);

		$this->assertSame('LEAD-1', $answer['reference']);
		$this->assertCount(1, $this->submitter->calls);
		$call = $this->submitter->calls[0];
		$this->assertSame(['lead'], array_column($call['writes'], 'schema'));
		$this->assertSame('demo-key-1', $call['idempotencyKey']);
		$mapping = $call['writes'][0]['mapping'];
		$this->assertSame(['status' => 'open', 'source' => 'demo-access', 'category' => 'Zuiddrecht demo'], $mapping['fixed']);
		$properties = array_column($mapping['fields'], 'property', 'field');
		$this->assertSame('submitterEmail', $properties['contactEmail']);
		$this->assertSame('submitterOrganisation', $properties['organisation']);
		$this->assertSame('description', $properties['message']);
		$this->assertSame('notes', $properties['role']);
	}//end testADemoAccessRequestCreatesALead()

	/**
	 * A demo access request without an email address gives nobody anyone to give access to, so it is refused.
	 *
	 * @return void
	 */
	public function testADemoAccessRequestWithoutAnEmailAddressIsRefused(): void {
		try {
			$this->service()->submitByKey(key: 'demo-access', payload: ['contactName' => 'Sanne de Wit', 'message' => 'Hallo']);
			$this->fail('A request without an email address must be refused');
		} catch (WebFormSubmitException $e) {
			$this->assertSame(400, $e->getStatus());
		}

		$this->assertSame([], $this->submitter->calls);
	}//end testADemoAccessRequestWithoutAnEmailAddressIsRefused()

	/**
	 * A filled honeypot stores nothing and the answer carries no reference.
	 *
	 * @return void
	 */
	public function testFilledHoneypotStoresNothing(): void {
		$service = $this->service();
		try {
			$service->submitByKey(key: 'website-support', payload: ['message' => 'Buy now', 'website' => 'http://spam.example']);
			$this->fail('A filled honeypot must be refused');
		} catch (WebFormSubmitException $e) {
			$this->assertSame(400, $e->getStatus());
			$this->assertSame(WebFormIntakeService::REFUSED, $e->getMessage());
		}

		$this->assertSame([], $this->submitter->calls);
	}//end testFilledHoneypotStoresNothing()

	/**
	 * The control for the honeypot test: the same submit with the honeypot empty is accepted.
	 *
	 * @return void
	 */
	public function testEmptyHoneypotIsAccepted(): void {
		$this->service()->submitByKey(key: 'website-support', payload: ['message' => 'Buy now', 'website' => '']);

		$this->assertCount(1, $this->submitter->calls);
	}//end testEmptyHoneypotIsAccepted()

	/**
	 * A key with no published form is refused with the same message as every refusal; a draft form does not count.
	 *
	 * @return void
	 */
	public function testUnknownOrDraftKeyIsRefused(): void {
		foreach (['website-careers', 'half-made', ''] as $key) {
			try {
				$this->service()->submitByKey(key: $key, payload: ['message' => 'Hi']);
				$this->fail('Key ' . $key . ' must be refused');
			} catch (WebFormSubmitException $e) {
				$this->assertSame(400, $e->getStatus());
				$this->assertSame(WebFormIntakeService::REFUSED, $e->getMessage());
			}

			$this->assertSame([], $this->submitter->calls);
		}
	}//end testUnknownOrDraftKeyIsRefused()

	/**
	 * A submit without a message and without an email address gives nobody anything to act on.
	 *
	 * @return void
	 */
	public function testEmptySubmitIsRefused(): void {
		$service = $this->service();
		$payloads = [
			['contactName' => 'Jane', 'message' => '   '],
			['contactName' => 'Jane', 'source' => 'website-support'],
		];
		foreach ($payloads as $payload) {
			try {
				$service->submitByKey(key: 'website-support', payload: $payload);
				$this->fail(message: 'A submit with nothing to act on must be refused');
			} catch (WebFormSubmitException $e) {
				$this->assertSame(expected: 400, actual: $e->getStatus());
				$this->assertSame(expected: WebFormIntakeService::REFUSED, actual: $e->getMessage());
			}
		}

		$this->assertSame(expected: [], actual: $this->submitter->calls);
	}//end testEmptySubmitIsRefused()

	/**
	 * An answer over the limit is refused whole, never cut.
	 *
	 * @return void
	 */
	public function testOversizedAnswerIsRefused(): void {
		$service = $this->service();
		$this->expectException(WebFormSubmitException::class);
		try {
			$service->submitByKey(key: 'website-support', payload: ['message' => str_repeat('a', 20001)]);
		} finally {
			$this->assertSame([], $this->submitter->calls);
		}
	}//end testOversizedAnswerIsRefused()

	/**
	 * A blank title is filled from the organisation, as the form's fallbacks say; a nested shape is dropped.
	 *
	 * @return void
	 */
	public function testFallbackFillsTheTitleAndNestedShapesAreDropped(): void {
		$this->service()->submitByKey(
			key: 'website-partner',
			payload: ['organisation' => 'Acme BV', 'contactEmail' => 'a@acme.example', 'contactPhone' => ['x' => ['y']]]
		);

		$payload = $this->submitter->calls[0]['payload'];
		$this->assertSame('Acme BV', $payload['title']);
		$this->assertArrayNotHasKey('contactPhone', $payload);
	}//end testFallbackFillsTheTitleAndNestedShapesAreDropped()

	/**
	 * The Idempotency-Key reaches OpenRegister, which repeats the first answer for a retry.
	 *
	 * @return void
	 */
	public function testIdempotencyKeyIsPassedOn(): void {
		$this->service()->submitByKey(key: 'website-support', payload: ['message' => 'Hi'], idempotencyKey: 'abc-123');

		$this->assertSame('abc-123', $this->submitter->calls[0]['idempotencyKey']);
	}//end testIdempotencyKeyIsPassedOn()

	/**
	 * A payload the destination refuses answers 422 with OpenRegister's findings.
	 *
	 * @return void
	 */
	public function testRefusedPayloadKeepsItsFindings(): void {
		$findings = [['property' => 'reporterEmail', 'code' => 'format', 'message' => 'Not an email address.']];
		try {
			$this->service(throw: new FakeRefusal('Please check the answers.', 422, $findings))
				->submitByKey(key: 'website-support', payload: ['message' => 'Hi', 'contactEmail' => 'nope']);
			$this->fail('A refused payload must throw');
		} catch (WebFormSubmitException $e) {
			$this->assertSame(422, $e->getStatus());
			$this->assertSame($findings, $e->getFindings());
		}
	}//end testRefusedPayloadKeepsItsFindings()

	/**
	 * A destination that is down, missing or refuses the account reads "try again later", with nothing stored.
	 *
	 * @return void
	 */
	public function testOutageAndMisconfigurationAnswer503(): void {
		foreach ([new FakeRefusal('down', 503), new FakeRefusal('not allowed', 403), new FakeRefusal('gone', 404), new RuntimeException('db')] as $throw) {
			try {
				$this->service(throw: $throw)->submitByKey(key: 'website-support', payload: ['message' => 'Hi']);
				$this->fail('An outage must throw');
			} catch (WebFormSubmitException $e) {
				$this->assertSame(503, $e->getStatus());
				$this->assertSame(WebFormIntakeService::TRY_LATER, $e->getMessage());
				$this->assertSame([], $e->getFindings());
			}
		}
	}//end testOutageAndMisconfigurationAnswer503()

	/**
	 * Forms that cannot be read (no register configured) answer 503, not a refusal of the visitor.
	 *
	 * @return void
	 */
	public function testUnconfiguredRegisterAnswers503(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('');
		$container = new FakeContainer();
		$users = $this->createMock(IUserManager::class);
		$service = new WebFormIntakeService(
			new WebFormFinder($config, $this->contractOver(new FakeObjectStore()), registerResolver: new RegisterResolverService(appConfig: $config)),
			$container,
			new SystemServiceAccount($users, $this->createMock(IUserSession::class), $this->createMock(ISecureRandom::class)),
			$this->createMock(LoggerInterface::class)
		);

		$this->expectExceptionObject(new WebFormSubmitException(WebFormIntakeService::TRY_LATER, 503));
		$service->submitByKey(key: 'website-support', payload: ['message' => 'Hi']);
	}//end testUnconfiguredRegisterAnswers503()

	/**
	 * A published form with no destination is the site owner's problem: 503, nothing submitted.
	 *
	 * @return void
	 */
	public function testFormWithoutDestinationAnswers503(): void {
		$service = $this->service();
		try {
			$service->submit(form: ['id' => 'x', 'status' => 'published'], payload: ['message' => 'Hi']);
			$this->fail('A form without a destination must throw');
		} catch (WebFormSubmitException $e) {
			$this->assertSame(503, $e->getStatus());
		}

		$this->assertSame([], $this->submitter->calls);
	}//end testFormWithoutDestinationAnswers503()

	/**
	 * Strings are trimmed, plain numbers and booleans pass, blanks and other shapes are dropped, lists keep their filled items.
	 *
	 * @return void
	 */
	public function testAnswersAreCleanedByShape(): void {
		$this->service()->submitByKey(
			key: 'website-support',
			payload: [
				'message' => '  Hello  ',
				'count' => 3,
				'score' => 1.5,
				'consent' => false,
				'nothing' => null,
				'topics' => [' billing ', '', 'login', 7],
				'blanks' => ['', '  '],
				'nested' => ['a', ['b']],
				'emptyList' => [],
			]
		);

		$payload = $this->submitter->calls[0]['payload'];
		$this->assertSame('Hello', $payload['message']);
		$this->assertSame(3, $payload['count']);
		$this->assertSame(1.5, $payload['score']);
		$this->assertFalse($payload['consent']);
		$this->assertSame(['billing', 'login', 7], $payload['topics']);
		foreach (['nothing', 'blanks', 'nested', 'emptyList'] as $dropped) {
			$this->assertArrayNotHasKey($dropped, $payload, $dropped . ' must be dropped');
		}
	}//end testAnswersAreCleanedByShape()

	/**
	 * One list item over the limit refuses the whole submit.
	 *
	 * @return void
	 */
	public function testOversizedListItemIsRefused(): void {
		$service = $this->service();
		try {
			$service->submitByKey(key: 'website-support', payload: ['message' => 'Hi', 'topics' => ['ok', str_repeat('a', 20001)]]);
			$this->fail('An oversized list item must be refused');
		} catch (WebFormSubmitException $e) {
			$this->assertSame(400, $e->getStatus());
			$this->assertSame(WebFormIntakeService::REFUSED, $e->getMessage());
		}

		$this->assertSame([], $this->submitter->calls);
	}//end testOversizedListItemIsRefused()

	/**
	 * A honeypot sent as a list is a shape no form produces and is refused.
	 *
	 * @return void
	 */
	public function testListHoneypotIsRefused(): void {
		$service = $this->service();
		try {
			$service->submitByKey(key: 'website-support', payload: ['message' => 'Hi', '_hp' => ['']]);
			$this->fail('A list honeypot must be refused');
		} catch (WebFormSubmitException $e) {
			$this->assertSame(400, $e->getStatus());
		}

		$this->assertSame([], $this->submitter->calls);
	}//end testListHoneypotIsRefused()

	/**
	 * A stored submit's campaign values update the matched contact's last touch.
	 *
	 * @return void
	 */
	public function testAStoredSubmitRecordsItsCampaignTouch(): void {
		$store = new InMemoryListObjectStore(['contact' => [['uuid' => 'contact-1', 'email' => 'jane@example.com']]]);
		$this->service(touches: $this->recorderOver(store: $store))->submitByKey(
			key: 'website-support',
			payload: ['message' => 'Hi', 'contactEmail' => 'jane@example.com', 'utmCampaign' => 'voorjaar', 'utmSource' => 'nieuwsbrief', 'pageUrl' => 'https://conduction.nl/contact', 'source' => 'website-support']
		);

		$this->assertSame(1, $store->countOf('touchpoint'));
		$touch = $store->find('contact', 'contact-1')['lastTouch'];
		$this->assertSame('voorjaar', $touch['campaign']);
		$this->assertSame('nieuwsbrief', $touch['source']);
		$this->assertSame('https://conduction.nl/contact', $touch['landingPage']);
		// The form's fixed values still win: the visitor's campaign values set nothing on the ticket.
		$this->assertSame('website', $this->submitter->calls[0]['writes'][0]['mapping']['fixed']['channel']);
	}//end testAStoredSubmitRecordsItsCampaignTouch()

	/**
	 * A submit that did not reach its destination records no touch.
	 *
	 * @return void
	 */
	public function testARefusedSubmitRecordsNoTouch(): void {
		$store = new InMemoryListObjectStore(['contact' => [['uuid' => 'contact-1', 'email' => 'jane@example.com']]]);
		try {
			$this->service(throw: new RuntimeException('down'), touches: $this->recorderOver(store: $store))->submitByKey(
				key: 'website-support',
				payload: ['message' => 'Hi', 'contactEmail' => 'jane@example.com', 'utmCampaign' => 'voorjaar']
			);
			$this->fail('A failed destination must throw');
		} catch (WebFormSubmitException $e) {
			$this->assertSame(503, $e->getStatus());
		}

		$this->assertSame(0, $store->countOf('touchpoint'));
	}//end testARefusedSubmitRecordsNoTouch()

	/**
	 * A touch recorder over an in-memory store.
	 *
	 * @param InMemoryListObjectStore $store The store.
	 *
	 * @return SubmissionTouchRecorder
	 */
	private function recorderOver(InMemoryListObjectStore $store): SubmissionTouchRecorder {
		$config = $this->createMock(IAppConfig::class);

		return new SubmissionTouchRecorder(
			new TouchpointService($store),
			new CampaignService($store, $config, new CampaignLinkDecorator($config)),
			$store,
			$this->createMock(LoggerInterface::class)
		);
	}//end recorderOver()

	/**
	 * A stored submit is counted once for its form; a refused one is not counted.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check
	 */
	public function testAStoredSubmitIsCountedForItsForm(): void {
		$counts = $this->createMock(originalClassName: WebFormSubmissionCount::class);
		$counts->expects($this->once())->method('record')->with('form-0');
		$this->service(counts: $counts)->submitByKey(key: 'website-support', payload: ['message' => 'Hi']);

		$refused = $this->createMock(originalClassName: WebFormSubmissionCount::class);
		$refused->expects($this->never())->method('record');
		try {
			$this->service(throw: new RuntimeException('down'), counts: $refused)->submitByKey(key: 'website-support', payload: ['message' => 'Hi']);
			$this->fail(message: 'An outage must refuse the submit');
		} catch (WebFormSubmitException $e) {
			$this->assertSame(expected: 503, actual: $e->getStatus());
		}
	}//end testAStoredSubmitIsCountedForItsForm()

	/**
	 * A count that fails never refuses a submit that is already stored.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check
	 */
	public function testAFailingCountKeepsTheSubmit(): void {
		$counts = $this->createMock(originalClassName: WebFormSubmissionCount::class);
		$counts->method('record')->willThrowException(new RuntimeException('config table locked'));

		$answer = $this->service(counts: $counts)->submitByKey(key: 'website-support', payload: ['message' => 'Hi']);

		$this->assertSame(expected: 'TICKET-1', actual: $answer['reference']);
		$this->assertCount(expectedCount: 1, haystack: $this->submitter->calls);
	}//end testAFailingCountKeepsTheSubmit()
}//end class
