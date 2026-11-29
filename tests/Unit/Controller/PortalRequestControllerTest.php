<?php

/**
 * Contract tests for PortalRequestController.
 *
 * The reply endpoint takes a request id straight from the URL on a route that
 * carries no Nextcloud session, so the per-customer scoping is the only thing
 * between a guessed id and another customer's case history. The tests wire the
 * REAL PortalRequestService and the REAL scope resolver so that guessed id
 * really travels the production filter, and they pin the customer-safe
 * projection: internal notes must never appear in a reply response.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\PortalRequestController;
use OCA\Pipelinq\Kernel\Contracts\PortalRequestAttachmentsInterface;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCA\Pipelinq\Service\Portal\PortalAuditService;
use OCA\Pipelinq\Service\Portal\PortalDelegationService;
use OCA\Pipelinq\Service\Portal\PortalException;
use OCA\Pipelinq\Service\Portal\PortalObjectRepository;
use OCA\Pipelinq\Service\Portal\PortalRequestGuard;
use OCA\Pipelinq\Service\Portal\PortalRequestService;
use OCA\Pipelinq\Service\Portal\PortalScopeResolver;
use OCA\Pipelinq\Service\Portal\PortalTenantService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for PortalRequestController.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The real request service and
 *  scope resolver bring their own collaborators; wiring them is the point.
 */
class PortalRequestControllerTest extends TestCase {

	/**
	 * Fixed clock.
	 *
	 * @var int
	 */
	private const NOW = 1800000000;

	/**
	 * The authenticated account.
	 *
	 * @var array<string, mixed>
	 */
	private const ACCOUNT = [
		'@self' => ['id' => 'acct-1'],
		'status' => 'active',
		'linkedContactId' => 'contact-own',
		'linkedOrganisationId' => 'client-own',
	];

	/**
	 * A request ticket the account owns, waiting for the customer, carrying
	 * internal notes and the handler's message to the customer.
	 *
	 * @var array<string, mixed>
	 */
	private const OWN_REQUEST = [
		'@self' => ['id' => 'req-own', 'updated' => '2026-03-01T09:10:00+00:00'],
		'ticketType' => 'request',
		'contact' => 'contact-own',
		'title' => 'Broken scanner',
		'description' => 'The scanner stopped reading barcodes.',
		'caseReference' => 'REQ-0001',
		'category' => 'cat-hardware',
		'status' => 'awaiting_customer',
		'occurredAt' => '2026-03-01T09:00:00+00:00',
		'assignee' => 'agent-nine',
		'notes' => 'Customer is on the churn watchlist, handle gently.',
		'customerMessage' => 'Could you confirm the serial number?',
	];

	/**
	 * A request owned by another customer.
	 *
	 * @var array<string, mixed>
	 */
	private const FOREIGN_REQUEST = [
		'@self' => ['id' => 'req-foreign'],
		'ticketType' => 'request',
		'contact' => 'contact-someone-else',
		'title' => 'Confidential complaint',
		'description' => 'Secret complaint body.',
		'status' => 'awaiting_customer',
		'customerMessage' => 'Another customer conversation.',
	];

	/**
	 * Request parameters.
	 *
	 * @var array<string, mixed>
	 */
	private array $params = [];

	/**
	 * Captured save payloads as [id, data].
	 *
	 * @var array<int, array{0: string|null, 1: array<string, mixed>}>
	 */
	private array $saved = [];

	/**
	 * The tenant config the tenant service answers with.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $tenantConfig = null;

	/**
	 * The main-register reader mock.
	 *
	 * @var MainRegisterReader&MockObject
	 */
	private $reader;

	/**
	 * The attachment store, when a test sets one.
	 *
	 * @var (PortalRequestAttachmentsInterface&MockObject)|null
	 */
	private $attachments = null;

	/**
	 * What the request's `file` upload field holds.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $upload = null;

	/**
	 * The guard mock.
	 *
	 * @var PortalRequestGuard&MockObject
	 */
	private $guard;

	/**
	 * Reset per-test state.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->params = [];
		$this->saved = [];
		$this->reader = $this->createMock(MainRegisterReader::class);
		$this->guard = $this->createMock(PortalRequestGuard::class);

		$this->reader->method('save')->willReturnCallback(
			function (string $schemaKey, array $data, ?string $id = null): array {
				$this->saved[] = [$id, $data];
				return $data;
			}
		);
	}//end setUp()

	/**
	 * Build the controller over the real request service.
	 *
	 * @return PortalRequestController The controller.
	 */
	private function build(): PortalRequestController {
		$repository = $this->createMock(PortalObjectRepository::class);
		$repository->method('idOf')->willReturnCallback(
			static fn (array $object): ?string => ($object['@self']['id'] ?? $object['id'] ?? null)
		);

		$delegations = $this->createMock(PortalDelegationService::class);
		$delegations->method('getActiveScopes')->willReturn([]);

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(self::NOW);
		$time->method('getDateTime')->willReturnCallback(
			static fn (): \DateTime => new \DateTime('@' . self::NOW)
		);

		$requests = new PortalRequestService($this->reader,
			new PortalScopeResolver($repository, $delegations),
			$this->createMock(PortalAuditService::class),
			$this->createMock(IEventDispatcher::class),
			$time,
			$this->createMock(LoggerInterface::class)
		);

		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			fn (string $key, mixed $default = null): mixed => ($this->params[$key] ?? $default)
		);

		$request->method('getUploadedFile')->willReturnCallback(fn (string $key): mixed => ($key === 'file' ? $this->upload : null));

		$tenant = $this->createMock(PortalTenantService::class);
		$tenant->method('getConfig')->with('tenant-a')->willReturnCallback(fn (): ?array => $this->tenantConfig);

		return new PortalRequestController($request,
			$this->guard,
			$this->createMock(LoggerInterface::class),
			$requests,
			$tenant,
			$this->attachments ?? $this->createMock(PortalRequestAttachmentsInterface::class)
		);
	}//end build()

	/**
	 * Authenticate the guard as the fixture account.
	 *
	 * @return void
	 */
	private function authenticate(): void {
		$this->guard->method('authenticate')->willReturn(
			[
				'account' => self::ACCOUNT,
				'accountId' => 'acct-1',
				'session' => ['@self' => ['id' => 'sess-live'], 'accountId' => 'acct-1'],
				'tenantId' => 'tenant-a',
			]
		);
		$this->guard->method('resolveTenant')->willReturn('tenant-a');
	}//end authenticate()

	/**
	 * A reply on the customer's own request answers 200 with the customer-safe
	 * detail and appends the message.
	 *
	 * @return void
	 */
	public function testReplyAppendsTheMessageAndReturnsTheDetail(): void {
		$this->authenticate();
		$this->reader->method('find')->willReturn(self::OWN_REQUEST);
		$this->params = ['message' => '  Serial number is SN-4711.  '];

		$response = $this->build()->reply('req-own');
		$body = $response->getData();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('req-own', $body['id']);
		$this->assertSame('REQ-0001', $body['number']);
		$this->assertSame('Broken scanner', $body['subject']);
		$this->assertSame('The scanner stopped reading barcodes.', $body['body']);

		$this->assertCount(1, $this->saved);
		$this->assertSame('req-own', $this->saved[0][0]);
		$replies = $this->saved[0][1]['portalReplies'];
		$this->assertCount(1, $replies);
		$this->assertSame('Serial number is SN-4711.', $replies[0]['message']);
		// The internal notes string is left exactly as it was (pipelinq#2038).
		$this->assertSame('Customer is on the churn watchlist, handle gently.', $this->saved[0][1]['notes']);
	}//end testReplyAppendsTheMessageAndReturnsTheDetail()

	/**
	 * Internal notes must never reach the customer: the reply response carries
	 * only the customer-visible ones.
	 *
	 * @return void
	 */
	public function testReplyResponseStripsInternalNotes(): void {
		$this->authenticate();
		$this->reader->method('find')->willReturn(self::OWN_REQUEST);
		$this->params = ['message' => 'Serial number is SN-4711.'];

		$body = $this->build()->reply('req-own')->getData();

		$this->assertCount(2, $body['notes']);
		$this->assertSame(
			['Could you confirm the serial number?', 'Serial number is SN-4711.'],
			array_column($body['notes'], 'message')
		);
		$this->assertStringNotContainsString('churn watchlist', (string)json_encode($body));
		$this->assertArrayNotHasKey('visibility', $body['notes'][0]);
	}//end testReplyResponseStripsInternalNotes()

	/**
	 * Replying unpauses the case: an awaiting_customer ticket moves to
	 * in_progress and the reply affordance closes.
	 *
	 * @return void
	 */
	public function testReplyUnpausesAnAwaitingCustomerRequest(): void {
		$this->authenticate();
		$this->reader->method('find')->willReturn(self::OWN_REQUEST);
		$this->params = ['message' => 'Serial number is SN-4711.'];

		$body = $this->build()->reply('req-own')->getData();

		$this->assertSame('in_progress', $this->saved[0][1]['status']);
		$this->assertSame('in_progress', $body['status']);
		$this->assertFalse($body['canReply']);
	}//end testReplyUnpausesAnAwaitingCustomerRequest()

	/**
	 * The assignee is withheld unless the tenant exposes it.
	 *
	 * @return void
	 */
	public function testReplyResponseHidesTheAssignee(): void {
		$this->authenticate();
		$this->reader->method('find')->willReturn(self::OWN_REQUEST);
		$this->params = ['message' => 'Serial number is SN-4711.'];

		$body = $this->build()->reply('req-own')->getData();

		$this->assertArrayNotHasKey('assignee', $body);
		$this->assertTrue($body['assigneeHidden']);
		$this->assertStringNotContainsString('agent-nine', (string)json_encode($body));
	}//end testReplyResponseHidesTheAssignee()

	/**
	 * The persisted record must keep every field the reply did not touch — a
	 * read-modify-write that dropped fields would silently destroy case data.
	 *
	 * @return void
	 */
	public function testReplyPreservesFieldsItDoesNotTouch(): void {
		$this->authenticate();
		$this->reader->method('find')->willReturn(self::OWN_REQUEST);
		$this->params = ['message' => 'Serial number is SN-4711.'];

		$this->build()->reply('req-own');
		$written = $this->saved[0][1];

		$this->assertSame('Broken scanner', $written['title']);
		$this->assertSame('contact-own', $written['contact']);
		$this->assertSame('agent-nine', $written['assignee']);
		$this->assertSame('REQ-0001', $written['caseReference']);
		$this->assertSame('cat-hardware', $written['category']);
		$this->assertSame('2026-03-01T09:00:00+00:00', $written['occurredAt']);
		$this->assertSame('request', $written['ticketType']);
	}//end testReplyPreservesFieldsItDoesNotTouch()

	/**
	 * IDOR guard: replying to another customer's request id must answer 404,
	 * write nothing, and disclose none of that request's content.
	 *
	 * @return void
	 */
	public function testReplyReturnsNotFoundForAnotherCustomersRequest(): void {
		$this->authenticate();
		$this->reader->method('find')->willReturn(self::FOREIGN_REQUEST);
		$this->params = ['message' => 'Injecting a reply into someone else s case.'];

		$response = $this->build()->reply('req-foreign');
		$body = $response->getData();

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame('notFound', $body['errorCode']);
		$this->assertSame([], $this->saved);
		$this->assertStringNotContainsString('Confidential complaint', (string)json_encode($body));
		$this->assertStringNotContainsString('Another customer conversation', (string)json_encode($body));
	}//end testReplyReturnsNotFoundForAnotherCustomersRequest()

	/**
	 * A foreign id and an unknown id must be indistinguishable, so request ids
	 * cannot be enumerated through this endpoint.
	 *
	 * @return void
	 */
	public function testReplyDoesNotLeakExistenceOfForeignRequests(): void {
		$this->authenticate();
		$this->reader->method('find')->willReturnCallback(
			static fn (string $schemaKey, string $id): ?array => ($id === 'req-foreign' ? self::FOREIGN_REQUEST : null)
		);
		$this->params = ['message' => 'Probe.'];

		$controller = $this->build();
		$foreign = $controller->reply('req-foreign');
		$unknown = $controller->reply('req-does-not-exist');

		$this->assertSame($unknown->getStatus(), $foreign->getStatus());
		$this->assertSame($unknown->getData(), $foreign->getData());
		$this->assertSame([], $this->saved);
	}//end testReplyDoesNotLeakExistenceOfForeignRequests()

	/**
	 * An empty message is a 400 missingFields and writes nothing.
	 *
	 * @return void
	 */
	public function testReplyRejectsAnEmptyMessage(): void {
		$this->authenticate();
		$this->reader->method('find')->willReturn(self::OWN_REQUEST);
		$this->params = ['message' => ''];

		$response = $this->build()->reply('req-own');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('missingFields', $response->getData()['errorCode']);
		$this->assertSame([], $this->saved);
	}//end testReplyRejectsAnEmptyMessage()

	/**
	 * A whitespace-only message is empty after trimming and is refused too.
	 *
	 * @return void
	 */
	public function testReplyRejectsAWhitespaceOnlyMessage(): void {
		$this->authenticate();
		$this->reader->method('find')->willReturn(self::OWN_REQUEST);
		$this->params = ['message' => "   \n\t  "];

		$response = $this->build()->reply('req-own');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('missingFields', $response->getData()['errorCode']);
		$this->assertSame([], $this->saved);
	}//end testReplyRejectsAWhitespaceOnlyMessage()

	/**
	 * The stored note's visibility and author are set by the server. A client
	 * that submits its own visibility/author must not be able to plant a note
	 * that the agent console renders as internal or as staff-authored.
	 *
	 * @return void
	 */
	public function testReplyIgnoresClientSuppliedNoteMetadata(): void {
		$this->authenticate();
		$this->reader->method('find')->willReturn(self::OWN_REQUEST);
		$this->params = [
			'message' => 'Legitimate looking text.',
			'visibility' => 'internal',
			'author' => 'agent-nine',
			'createdAt' => '2020-01-01T00:00:00+00:00',
		];

		$body = $this->build()->reply('req-own')->getData();
		$reply = $this->saved[0][1]['portalReplies'][0];

		// The server writes only the message and its own timestamp.
		$this->assertSame(['message', 'createdAt'], array_keys($reply));
		$this->assertNotSame('2020-01-01T00:00:00+00:00', $reply['createdAt']);
		$authors = array_column($body['notes'], 'author', 'message');
		$this->assertSame('customer', $authors['Legitimate looking text.']);
		$this->assertSame('Customer is on the churn watchlist, handle gently.', $this->saved[0][1]['notes']);
	}//end testReplyIgnoresClientSuppliedNoteMetadata()

	/**
	 * Replying requires a live portal session; anonymous callers get 401 and
	 * nothing is read or written.
	 *
	 * @return void
	 */
	public function testReplyReturnsUnauthorizedWithoutASession(): void {
		$this->guard->method('authenticate')->willThrowException(
			new PortalException(Http::STATUS_UNAUTHORIZED, 'unauthenticated', 'Niet ingelogd.')
		);
		$this->reader->expects($this->never())->method('find');
		$this->params = ['message' => 'Serial number is SN-4711.'];

		$response = $this->build()->reply('req-own');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame('unauthenticated', $response->getData()['errorCode']);
		$this->assertSame([], $this->saved);
	}//end testReplyReturnsUnauthorizedWithoutASession()

	/**
	 * The list carries only the customer's own requests, with the paging asked for.
	 *
	 * @return void
	 */
	public function testIndexListsOnlyTheCustomersOwnRequests(): void {
		$this->authenticate();
		$this->reader->method('findAll')->willReturn([self::OWN_REQUEST, self::FOREIGN_REQUEST]);
		$this->params = ['page' => '1', 'perPage' => '5'];

		$response = $this->build()->index();
		$body = $response->getData();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame([1, 1, 5], [$body['total'], $body['page'], $body['perPage']]);
		$this->assertSame(['req-own'], array_column($body['items'], 'id'));
		$this->assertStringNotContainsString('Confidential complaint', (string)json_encode($body));
	}//end testIndexListsOnlyTheCustomersOwnRequests()

	/**
	 * Without a session the list is refused and nothing is read.
	 *
	 * @return void
	 */
	public function testIndexReturnsUnauthorizedWithoutASession(): void {
		$this->guard->method('authenticate')->willThrowException(new PortalException(Http::STATUS_UNAUTHORIZED, 'unauthenticated', 'Niet ingelogd.'));
		$this->reader->expects($this->never())->method('findAll');

		$response = $this->build()->index();

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame('unauthenticated', $response->getData()['errorCode']);
	}//end testIndexReturnsUnauthorizedWithoutASession()

	/**
	 * The customer's own request comes back without internal notes; the
	 * assignee stays hidden unless the tenant exposes it.
	 *
	 * @return void
	 */
	public function testShowReturnsTheOwnRequestAndHidesTheAssigneeByDefault(): void {
		$this->authenticate();
		$this->reader->method('find')->willReturn(self::OWN_REQUEST);

		$hidden = $this->build()->show('req-own');
		$this->tenantConfig = ['exposeAssigneeName' => 'yes'];
		$stillHidden = $this->build()->show('req-own')->getData();
		$this->tenantConfig = ['exposeAssigneeName' => true];
		$exposed = $this->build()->show('req-own')->getData();

		$this->assertSame(Http::STATUS_OK, $hidden->getStatus());
		$this->assertSame('req-own', $hidden->getData()['id']);
		$this->assertTrue($hidden->getData()['assigneeHidden']);
		$this->assertArrayNotHasKey('assignee', $hidden->getData());
		$this->assertStringNotContainsString('churn watchlist', (string)json_encode($hidden->getData()));
		$this->assertTrue($stillHidden['assigneeHidden']);
		$this->assertSame('agent-nine', $exposed['assignee']);
		$this->assertArrayNotHasKey('assigneeHidden', $exposed);
	}//end testShowReturnsTheOwnRequestAndHidesTheAssigneeByDefault()

	/**
	 * Another customer's request and an unknown id answer the same 404.
	 *
	 * @return void
	 */
	public function testShowReturnsNotFoundForForeignAndUnknownRequests(): void {
		$this->authenticate();
		$this->reader->method('find')->willReturnOnConsecutiveCalls(self::FOREIGN_REQUEST, null);

		$foreign = $this->build()->show('req-foreign');
		$unknown = $this->build()->show('req-nope');

		foreach ([$foreign, $unknown] as $response) {
			$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
			$this->assertSame(['errorCode' => 'notFound', 'message' => 'Niet gevonden.'], $response->getData());
		}
	}//end testShowReturnsNotFoundForForeignAndUnknownRequests()

	/**
	 * A submitted request is stored as a new portal ticket from this account
	 * and answered 201 with its receipt; a non-list attachments value is ignored.
	 *
	 * @return void
	 */
	public function testCreateStoresTheRequestAndAnswersCreated(): void {
		$this->authenticate();
		$this->params = ['subject' => '  Printer jams ', 'body' => ' Every second page. ', 'attachments' => 'evil', 'categoryId' => 'cat-hardware'];

		$response = $this->build()->create();
		$body = $response->getData();

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame('new', $body['status']);
		$this->assertCount(1, $this->saved);
		$record = $this->saved[0][1];
		$this->assertSame(null, $this->saved[0][0]);
		$this->assertSame(['request', 'cat-hardware', 'new', 'portal', 'acct-1', []], [$record['ticketType'], $record['category'], $record['status'], $record['channel'], $record['reporterAccountId'], $record['attachmentIds']]);
		$this->assertSame('Printer jams', $record['title']);
	}//end testCreateStoresTheRequestAndAnswersCreated()

	/**
	 * A request without a subject or body is refused and nothing is stored.
	 *
	 * @return void
	 */
	public function testCreateRejectsMissingFields(): void {
		$this->authenticate();
		$this->params = ['subject' => ' ', 'body' => 'Only a body.'];

		$response = $this->build()->create();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('missingFields', $response->getData()['errorCode']);
		$this->assertSame([], $this->saved);
	}//end testCreateRejectsMissingFields()

	/**
	 * The attach route hands the signed-in account, the request id and the
	 * uploaded `file` field to the attachment store and answers 201.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
	 */
	public function testAttachStoresTheUploadedFileOnTheRequest(): void {
		$this->authenticate();
		$this->upload = ['name' => 'foto.png', 'tmp_name' => '/tmp/php123', 'error' => UPLOAD_ERR_OK, 'size' => 10];
		$this->attachments = $this->createMock(PortalRequestAttachmentsInterface::class);
		$this->attachments->expects($this->once())->method('attach')
			->with(
				$this->callback(static fn (array $account): bool => ($account['@self']['id'] ?? null) === 'acct-1'),
				'req-own',
				$this->upload
			)
			->willReturn(['id' => '501', 'name' => 'foto.png', 'size' => 10, 'attachmentCount' => 1]);

		$response = $this->build()->attach('req-own');

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame('501', $response->getData()['id']);
	}//end testAttachStoresTheUploadedFileOnTheRequest()

	/**
	 * No upload field reaches the store as an empty descriptor (it answers
	 * "choose a file"), and a store refusal keeps its status and code.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
	 */
	public function testAttachWithoutAFileKeepsTheStoresRefusal(): void {
		$this->authenticate();
		$this->attachments = $this->createMock(PortalRequestAttachmentsInterface::class);
		$this->attachments->method('attach')->with($this->anything(), 'req-own', [])
			->willThrowException(new PortalException(Http::STATUS_BAD_REQUEST, 'missingFile', 'Kies een bestand.'));

		$response = $this->build()->attach('req-own');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('missingFile', $response->getData()['errorCode']);
	}//end testAttachWithoutAFileKeepsTheStoresRefusal()
}//end class
