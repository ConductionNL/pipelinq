<?php

/**
 * Unit tests for QuoteSender.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Quote
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/archive/2026-11-25-products-quote-from-lead/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Quote;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Pipelinq\Service\CallerObjectReader;
use OCA\Pipelinq\Service\Letter\FilinqLetterAdapter;
use OCA\Pipelinq\Service\LineTotals\LineTotalMath;
use OCA\Pipelinq\Service\ProductCatalogService;
use OCA\Pipelinq\Service\Quote\QuoteMailer;
use OCA\Pipelinq\Service\Quote\QuoteRefusedException;
use OCA\Pipelinq\Service\Quote\QuoteSender;
use OCA\Pipelinq\Service\Quote\SentQuote;
use OCA\Pipelinq\Service\QuoteNumberSequence;
use OCA\Pipelinq\Service\QuoteService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\TicketService;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Render, mail and log; refuse without a recipient; keep the file when the mail fails.
 *
 * @spec openspec/changes/archive/2026-11-25-products-quote-from-lead/specs/product-catalog-quoting/spec.md#requirement-a-quote-is-sent-as-a-pdf-and-logged-req-qslice-002
 * @spec openspec/changes/archive/2026-11-25-products-quote-from-lead/specs/product-catalog-quoting/spec.md#requirement-the-quote-shows-vat-per-rate-req-qslice-003
 */
class QuoteSenderTest extends TestCase {

	private const LEAD = '0e1f2a3b-4c5d-4e6f-8a9b-0c1d2e3f4a5b';

	private const CLIENT = '6f1c1d2e-3b4a-4c5d-8e9f-0a1b2c3d4e5f';

	private const CONTACT = '1b2c3d4e-5f6a-4b7c-8d9e-0f1a2b3c4d5e';

	private const ADVICE = 'a1a1a1a1-0000-4000-8000-000000000001';

	private const BOOK = 'b2b2b2b2-0000-4000-8000-000000000002';

	/**
	 * The objects the caller may read, by id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $readable = [];

	/**
	 * The lead's lines.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $lines = [];

	/**
	 * The filters the lines were asked for with.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $lineQueries = [];

	/**
	 * The adapter double.
	 *
	 * @var FilinqLetterAdapter&MockObject
	 */
	private FilinqLetterAdapter $letters;

	/**
	 * The admin's PDF folder (Algemeen > Offertes); empty = filinq's own.
	 *
	 * @var string
	 */
	private string $folder = '';

	/**
	 * The mailer double.
	 *
	 * @var QuoteMailer&MockObject
	 */
	private QuoteMailer $mailer;

	/**
	 * The ticket store double.
	 *
	 * @var TicketService&MockObject
	 */
	private TicketService $tickets;

	/**
	 * The quote number sequence double.
	 *
	 * @var QuoteNumberSequence&MockObject
	 */
	private QuoteNumberSequence $numbers;

	/**
	 * When true the line query answers plain arrays instead of entities.
	 *
	 * @var bool
	 */
	private bool $arrayRows = false;

	/**
	 * The lead's salesQuotes.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $salesQuotes = [];

	/**
	 * The organisation settings (receipt_company_*).
	 *
	 * @var array<string, string>
	 */
	private array $company = [];

	/**
	 * The configured salesQuote schema id ('' when not configured).
	 *
	 * @var string
	 */
	private string $salesQuoteSchema = '17';

	/**
	 * A lead with a contact and a client, two lines at 21 and 9 percent.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->readable = [
			self::CLIENT  => ['name' => 'Bakkerij De Graaf', 'email' => 'info@degraaf.example'],
			self::CONTACT => ['firstName' => 'Kees', 'lastName' => 'Bakker', 'email' => 'kees@degraaf.example'],
			self::ADVICE  => ['name' => 'Advies', 'vatClass' => 'high'],
			self::BOOK    => ['name' => 'Handboek', 'vatClass' => 'low'],
		];
		$this->lines    = [
			['name' => 'Advies', 'product' => self::ADVICE, 'quantity' => 10, 'unitPrice' => 100, 'total' => 1000],
			['name' => 'Handboek', 'product' => self::BOOK, 'quantity' => 20, 'unitPrice' => 25, 'total' => 500],
		];
		$this->letters  = $this->createMock(originalClassName: FilinqLetterAdapter::class);
		$this->mailer   = $this->createMock(originalClassName: QuoteMailer::class);
		$this->tickets  = $this->createMock(originalClassName: TicketService::class);
		$this->numbers  = $this->createMock(originalClassName: QuoteNumberSequence::class);
	}//end setUp()

	/**
	 * The sender over a real QuoteService, ProductCatalogService and CallerObjectReader.
	 *
	 * @return QuoteSender
	 */
	private function sender(): QuoteSender {
		$folder  = $this->folder;
		$company  = $this->company;
		$sqSchema = $this->salesQuoteSchema;
		$config   = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				'quote_pdf_folder' => $folder,
				'register' => '7',
				'client_schema' => '11',
				'contact_schema' => '12',
				'product_schema' => '15',
				'leadProduct_schema' => '16',
				'salesQuote_schema' => $sqSchema,
				default => ($company[$key] ?? $default),
			}
		);

		$readable      = $this->readable;
		$objectService = $this->createMock(originalClassName: \OCA\OpenRegister\Service\ObjectService::class);
		$objectService->method('find')->willReturnCallback(
			static function (int|string $id) use ($readable): ?ObjectEntity {
				if (isset($readable[$id]) === false) {
					return null;
				}

				$entity = new ObjectEntity();
				$entity->setUuid((string) $id);
				$entity->setObject($readable[$id]);
				return $entity;
			}
		);
		$objectService->method('findAll')->willReturnCallback(
			function (array $config = []): array {
				if (($config['filters']['schema'] ?? '') === '17') {
					return array_map(
						static function (array $quote): ObjectEntity {
							$entity = new ObjectEntity();
							$entity->setObject($quote);
							return $entity;
						},
						$this->salesQuotes
					);
				}

				$this->lineQueries[] = $config;
				if ($this->arrayRows === true) {
					return $this->lines;
				}
				return array_map(
					static function (array $line): ObjectEntity {
						$entity = new ObjectEntity();
						$entity->setObject($line);
						return $entity;
					},
					$this->lines
				);
			}
		);

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($objectService);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);

		$catalog = new ProductCatalogService(
			appConfig: $config,
			logger: $logger,
			objectService: $this->createMock(originalClassName: ObjectServiceInterface::class),
			l10n: \OCA\Pipelinq\Tests\Unit\Support\SourceL10n::for(test: $this)
		);
		$quotes  = new QuoteService(catalog: $catalog, numbers: $this->numbers, math: new LineTotalMath());

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters)
		);

		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('getDisplayName')->willReturnCallback(
			static fn (string $uid): ?string => (['joost' => 'Joost Hermans'][$uid] ?? null)
		);

		return new QuoteSender(
			quotes: $quotes,
			letters: $this->letters,
			mailer: $this->mailer,
			tickets: $this->tickets,
			reader: new CallerObjectReader(container: $container, appConfig: $config, logger: $logger, registerResolver: new RegisterResolverService(appConfig: $config)),
			objectService: $objectService,
			appConfig: $config,
			l10n: $l10n,
			logger: $logger,
			users: $users
		);
	}//end sender()

	/**
	 * The lead as the controller hands it over.
	 *
	 * @return array<string, mixed>
	 */
	private static function lead(): array {
		return ['id' => self::LEAD, 'title' => 'Nieuw kantoor', 'client' => self::CLIENT, 'contact' => self::CONTACT, 'assignee' => 'sanne'];
	}//end lead()

	/**
	 * filinq renders and files the PDF.
	 *
	 * @return void
	 */
	private function filinqRenders(): void {
		$this->letters->method('renderInto')->willReturn(
			['content' => '%PDF-1.7 quote', 'fileId' => 4711, 'path' => '/Pipelinq/OFF-2026-0042 Nieuw kantoor.pdf', 'warnings' => []]
		);
	}//end filinqRenders()

	/**
	 * Without a date a quote holds the admin's number of days, thirty by default.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-an-admin-sets-how-quotes-are-numbered-how-long-they-hold-their-default-vat-rate-and-where-the-pdf-goes-req-qset-001
	 */
	public function testTheValidDaysAreTheAdmins(): void {
		$this->assertSame(expected: 30, actual: $this->sender()->validDays());
	}//end testTheValidDaysAreTheAdmins()

	/**
	 * The PDF goes to the admin's folder, with the year filled in; without a
	 * folder filinq picks its own.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-an-admin-sets-how-quotes-are-numbered-how-long-they-hold-their-default-vat-rate-and-where-the-pdf-goes-req-qset-001
	 */
	public function testThePdfGoesToTheAdminsFolder(): void {
		$this->numbers->method('next')->willReturn('OFF-2026-0042');
		$this->mailer->method('send')->willReturn(true);
		$this->tickets->method('save')->willReturnCallback(
			static function (string $ticketType, array $payload): ObjectEntity {
				$entity = new ObjectEntity();
				$entity->setObject(['id' => 'cm-1'] + $payload);
				return $entity;
			}
		);

		$folders = [];
		$this->letters->method('renderInto')->willReturnCallback(
			static function (string $templateId, array $dataRefs, array $output) use (&$folders): array {
				$folders[] = $output['targetPath'];
				return ['content' => '%PDF-1.7 quote', 'fileId' => 4711, 'path' => '/x.pdf', 'warnings' => []];
			}
		);

		$this->sender()->send(leadId: self::LEAD, lead: self::lead(), templateId: 'tpl-q', validUntil: '2026-12-17');
		$this->folder = '/Pipelinq/Offertes/{jaar}';
		$this->sender()->send(leadId: self::LEAD, lead: self::lead(), templateId: 'tpl-q', validUntil: '2026-12-17');

		$this->assertSame(expected: [null, 'Pipelinq/Offertes/'.date('Y')], actual: $folders);
	}//end testThePdfGoesToTheAdminsFolder()

	/**
	 * The contact receives the PDF; filinq gets the records, the totals per
	 * rate and the lines; the contact moment carries the number and the file.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-products-quote-from-lead/specs/product-catalog-quoting/spec.md#requirement-a-quote-is-sent-as-a-pdf-and-logged-req-qslice-002
	 */
	public function testSendsToTheContactAndLogsTheQuote(): void {
		$this->numbers->expects($this->once())->method('next')->willReturn('OFF-2026-0042');

		$rendered = null;
		$this->letters->expects($this->once())->method('renderInto')->willReturnCallback(
			static function (string $templateId, array $dataRefs, array $output) use (&$rendered): array {
				$rendered = [
					'templateId' => $templateId,
					'dataRefs'   => $dataRefs,
					'filename'   => $output['filename'],
					'outputMode' => 'both',
					'adHocData'  => $output['adHocData'],
				];
				return ['content' => '%PDF-1.7 quote', 'fileId' => 4711, 'path' => '/Pipelinq/OFF-2026-0042 Nieuw kantoor.pdf', 'warnings' => []];
			}
		);

		$mailed = null;
		$this->mailer->expects($this->once())->method('send')->willReturnCallback(
			static function (array $recipient, SentQuote $quote) use (&$mailed): bool {
				$mailed = [$recipient, $quote];
				return true;
			}
		);

		$saved = null;
		$this->tickets->expects($this->once())->method('save')->willReturnCallback(
			static function (string $ticketType, array $payload) use (&$saved): ObjectEntity {
				$saved  = [$ticketType, $payload];
				$entity = new ObjectEntity();
				$entity->setObject(['id' => 'cm-1'] + $payload);
				return $entity;
			}
		);

		$result = $this->sender()->send(leadId: self::LEAD, lead: self::lead(), templateId: 'tpl-q', validUntil: '2026-12-17');

		$this->assertSame(expected: 'tpl-q', actual: $rendered['templateId']);
		$this->assertSame(expected: 'both', actual: $rendered['outputMode']);
		$this->assertSame(expected: 'OFF-2026-0042 Nieuw kantoor', actual: $rendered['filename']);
		$this->assertSame(
			expected: [
				['register' => '7', 'schema' => 'lead', 'id' => self::LEAD],
				['register' => '7', 'schema' => 'client', 'id' => self::CLIENT],
				['register' => '7', 'schema' => 'contact', 'id' => self::CONTACT],
			],
			actual: $rendered['dataRefs']
		);
		$this->assertSame(
			expected: [
				'rates'        => [
					['rate' => 21, 'net' => 1000.0, 'vat' => 210.0, 'gross' => 1210.0, 'label' => '21%'],
					['rate' => 9, 'net' => 500.0, 'vat' => 45.0, 'gross' => 545.0, 'label' => '9%'],
				],
				'totalExclVat' => 1500.0,
				'totalVat'     => 255.0,
				'totalInclVat' => 1755.0,
			],
			actual: $rendered['adHocData']['totals']
		);
		$this->assertSame(expected: 'OFF-2026-0042', actual: $rendered['adHocData']['quote']['number']);
		$this->assertSame(expected: '2026-12-17', actual: $rendered['adHocData']['quote']['validUntil']);
		$this->assertSame(expected: 'Advies', actual: $rendered['adHocData']['lines'][0]['product']['name']);
		$this->assertSame(
			expected: ['filters' => ['register' => '7', 'schema' => '16', 'lead' => self::LEAD], 'limit' => 200],
			actual: $this->lineQueries[0]
		);

		$this->assertSame(expected: ['email' => 'kees@degraaf.example', 'name' => 'Kees Bakker', 'source' => 'contact'], actual: $mailed[0]);
		$this->assertSame(expected: 'OFF-2026-0042 Nieuw kantoor.pdf', actual: $mailed[1]->filename);
		$this->assertSame(expected: '%PDF-1.7 quote', actual: $mailed[1]->content);
		$this->assertSame(expected: 1755.0, actual: $mailed[1]->totalInclVat);

		$this->assertSame(expected: TicketService::TYPE_CONTACTMOMENT, actual: $saved[0]);
		$payload = $saved[1];
		unset($payload['occurredAt']);
		$this->assertSame(
			expected: [
				'lead'        => self::LEAD,
				'title'       => 'Quote OFF-2026-0042',
				'direction'   => 'outbound',
				'channel'     => 'quote',
				'outcome'     => 'handled',
				'description' => 'Quote OFF-2026-0042 sent to kees@degraaf.example, total EUR 1755.00 including VAT, valid until 2026-12-17.'
					.' A copy is filed at /Pipelinq/OFF-2026-0042 Nieuw kantoor.pdf.',
				'client'      => self::CLIENT,
				'contact'     => self::CONTACT,
			],
			actual: $payload
		);

		$this->assertSame(expected: 'OFF-2026-0042', actual: $result['number']);
		$this->assertSame(expected: 4711, actual: $result['fileId']);
		$this->assertSame(expected: '2026-12-17', actual: $result['validUntil']);
		$this->assertSame(expected: '/Pipelinq/OFF-2026-0042 Nieuw kantoor.pdf', actual: $result['path']);
		$this->assertSame(expected: 'cm-1', actual: $result['contactMomentId']);
		$this->assertSame(expected: 'contact', actual: $result['recipient']['source']);
	}//end testSendsToTheContactAndLogsTheQuote()

	/**
	 * A contact without an email address leaves the client as the recipient.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-products-quote-from-lead/specs/product-catalog-quoting/spec.md#requirement-a-quote-is-sent-as-a-pdf-and-logged-req-qslice-002
	 */
	public function testWithoutAContactEmailTheClientReceivesIt(): void {
		$this->readable[self::CONTACT]['email'] = '';

		$this->assertSame(
			expected: ['email' => 'info@degraaf.example', 'name' => 'Bakkerij De Graaf', 'source' => 'client'],
			actual: $this->sender()->recipientFor(lead: self::lead())
		);
	}//end testWithoutAContactEmailTheClientReceivesIt()

	/**
	 * A contact the caller may not read is not named on the quote or its contact moment.
	 *
	 * @return void
	 */
	public function testAnUnreadableContactIsLeftOut(): void {
		unset($this->readable[self::CONTACT]);
		$this->numbers->method('next')->willReturn('OFF-2026-0042');
		$this->filinqRenders();
		$this->mailer->method('send')->willReturn(true);

		$saved = null;
		$this->tickets->method('save')->willReturnCallback(
			static function (string $ticketType, array $payload) use (&$saved): ObjectEntity {
				$saved = $payload;
				return new ObjectEntity();
			}
		);

		$result = $this->sender()->send(leadId: self::LEAD, lead: self::lead(), templateId: 'tpl-q', validUntil: '2026-12-17');

		$this->assertArrayNotHasKey(key: 'contact', array: $saved);
		$this->assertSame(expected: self::CLIENT, actual: $saved['client']);
		$this->assertSame(expected: 'client', actual: $result['recipient']['source']);
	}//end testAnUnreadableContactIsLeftOut()

	/**
	 * Without any email address nothing is numbered, rendered, sent or logged.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-products-quote-from-lead/specs/product-catalog-quoting/spec.md#requirement-a-quote-is-sent-as-a-pdf-and-logged-req-qslice-002
	 */
	public function testWithoutARecipientNothingIsSentOrLogged(): void {
		$this->readable[self::CONTACT]['email'] = '';
		$this->readable[self::CLIENT]['email']  = 'not an address';
		$this->numbers->expects($this->never())->method('next');
		$this->letters->expects($this->never())->method('renderInto');
		$this->mailer->expects($this->never())->method('send');
		$this->tickets->expects($this->never())->method('save');

		try {
			$this->sender()->send(leadId: self::LEAD, lead: self::lead(), templateId: 'tpl-q', validUntil: '2026-12-17');
			$this->fail(message: 'A quote without a recipient must be refused.');
		} catch (QuoteRefusedException $e) {
			$this->assertSame(expected: 422, actual: $e->getStatus());
			$this->assertSame(expected: 'Add an email address to the contact or the client of this lead, then send the quote.', actual: $e->getMessage());
		}
	}//end testWithoutARecipientNothingIsSentOrLogged()

	/**
	 * A failed mail keeps the filed PDF, says where it is, and logs no contact moment.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-products-quote-from-lead/specs/product-catalog-quoting/spec.md#requirement-a-quote-is-sent-as-a-pdf-and-logged-req-qslice-002
	 */
	public function testAFailedMailLogsNothingAndNamesTheFile(): void {
		$this->numbers->method('next')->willReturn('OFF-2026-0042');
		$this->filinqRenders();
		$this->mailer->method('send')->willReturn(false);
		$this->tickets->expects($this->never())->method('save');

		try {
			$this->sender()->send(leadId: self::LEAD, lead: self::lead(), templateId: 'tpl-q', validUntil: '2026-12-17');
			$this->fail(message: 'A quote whose mail failed must be refused.');
		} catch (QuoteRefusedException $e) {
			$this->assertSame(expected: 502, actual: $e->getStatus());
			$this->assertSame(
				expected: ['number' => 'OFF-2026-0042', 'fileId' => 4711, 'path' => '/Pipelinq/OFF-2026-0042 Nieuw kantoor.pdf'],
				actual: $e->getDetails()
			);
		}
	}//end testAFailedMailLogsNothingAndNamesTheFile()

	/**
	 * A render filinq refuses is a 502 and nothing is mailed.
	 *
	 * @return void
	 */
	public function testARefusedRenderMailsNothing(): void {
		$this->numbers->method('next')->willReturn('OFF-2026-0042');
		$this->letters->method('renderInto')->willThrowException(new RuntimeException('filinq_render_failed: template broken'));
		$this->mailer->expects($this->never())->method('send');

		try {
			$this->sender()->send(leadId: self::LEAD, lead: self::lead(), templateId: 'tpl-q', validUntil: '2026-12-17');
			$this->fail(message: 'A refused render must be refused.');
		} catch (QuoteRefusedException $e) {
			$this->assertSame(expected: 502, actual: $e->getStatus());
			$this->assertSame(expected: ['reason' => 'filinq_render_failed: template broken'], actual: $e->getDetails());
		}
	}//end testARefusedRenderMailsNothing()

	/**
	 * Sending again takes the next number; the first quote is not touched.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-products-quote-from-lead/specs/product-catalog-quoting/spec.md#requirement-a-sent-quote-does-not-change-afterwards-req-qslice-004
	 */
	public function testSendingAgainTakesTheNextNumber(): void {
		$this->numbers->method('next')->willReturnOnConsecutiveCalls('OFF-2026-0042', 'OFF-2026-0043');
		$this->filinqRenders();
		$this->mailer->method('send')->willReturn(true);
		$this->tickets->method('save')->willReturn(new ObjectEntity());

		$sender = $this->sender();
		$first  = $sender->send(leadId: self::LEAD, lead: self::lead(), templateId: 'tpl-q', validUntil: '2026-12-17');
		$this->lines[0]['quantity'] = 12;
		$this->lines[0]['total']    = 1200;
		$second = $sender->send(leadId: self::LEAD, lead: self::lead(), templateId: 'tpl-q', validUntil: '2026-12-17');

		$this->assertSame(expected: 'OFF-2026-0042', actual: $first['number']);
		$this->assertSame(expected: 1755.0, actual: $first['totals']['totalInclVat']);
		$this->assertSame(expected: 'OFF-2026-0043', actual: $second['number']);
		$this->assertSame(expected: 1997.0, actual: $second['totals']['totalInclVat']);
	}//end testSendingAgainTakesTheNextNumber()

	/**
	 * The file name drops path characters and keeps the number first.
	 *
	 * @return void
	 */
	public function testTheFileNameIsSafe(): void {
		$this->assertSame(
			expected: 'OFF-2026-0042 Kantoor Utrecht en Zeist',
			actual: QuoteSender::filename(number: 'OFF-2026-0042', title: 'Kantoor / Utrecht  en Zeist')
		);
		$this->assertSame(expected: 'OFF-2026-0042', actual: QuoteSender::filename(number: 'OFF-2026-0042', title: ' ../ '));
	}//end testTheFileNameIsSafe()

	/**
	 * The contact moment is stamped with the moment it was sent.
	 *
	 * @return void
	 */
	public function testTheContactMomentCarriesTheMoment(): void {
		$quote   = new SentQuote(
			number: 'OFF-2026-0042',
			validUntil: '2026-12-17',
			totalInclVat: 1755.0,
			content: '%PDF',
			filename: 'OFF-2026-0042.pdf',
			fileId: null,
			path: null
		);
		$payload = $this->sender()->contactMomentPayload(
			target: ['leadId' => self::LEAD, 'contactId' => null, 'clientId' => null],
			quote: $quote,
			recipient: ['email' => 'a@b.example', 'name' => '', 'source' => 'client'],
			occurredAt: new DateTimeImmutable('2026-11-17T10:00:00+01:00')
		);

		$this->assertSame(expected: '2026-11-17T10:00:00+01:00', actual: $payload['occurredAt']);
		$this->assertSame(
			expected: 'Quote OFF-2026-0042 sent to a@b.example, total EUR 1755.00 including VAT, valid until 2026-12-17.',
			actual: $payload['description']
		);
		$this->assertArrayNotHasKey(key: 'client', array: $payload);
	}//end testTheContactMomentCarriesTheMoment()

	/**
	 * A reminder goes to the quote's recipient, takes no number, renders nothing and is logged on the email channel.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-a-reminder-about-a-sent-quote-is-mailed-and-logged-req-qslice-005
	 */
	public function testAReminderMailsTheContactAndIsLogged(): void {
		$this->numbers->expects($this->never())->method('next');
		$this->letters->expects($this->never())->method('renderInto');
		$this->mailer->expects($this->once())->method('sendReminder')
			->with(
				['email' => 'kees@degraaf.example', 'name' => 'Kees Bakker', 'source' => 'contact'],
				'OFF-2026-0141',
				'2026-11-28',
				'2026-12-28'
			)
			->willReturn(true);

		$saved = null;
		$this->tickets->expects($this->once())->method('save')->willReturnCallback(
			static function (string $ticketType, array $payload) use (&$saved): ObjectEntity {
				$saved  = [$ticketType, $payload];
				$entity = new ObjectEntity();
				$entity->setObject(['id' => 'cm-2'] + $payload);
				return $entity;
			}
		);

		$result = $this->sender()->remind(
			leadId: self::LEAD,
			lead: self::lead(),
			quote: ['number' => 'OFF-2026-0141', 'status' => 'sent', 'sentAt' => '2026-11-28T10:00:00+00:00', 'expiresAt' => '2026-12-28']
		);

		$this->assertSame(expected: 'OFF-2026-0141', actual: $result['number']);
		$this->assertSame(expected: 'cm-2', actual: $result['contactMomentId']);
		$this->assertSame(expected: TicketService::TYPE_CONTACTMOMENT, actual: $saved[0]);
		$this->assertSame(expected: 'Reminder for quote OFF-2026-0141', actual: $saved[1]['title']);
		$this->assertSame(expected: 'email', actual: $saved[1]['channel']);
		$this->assertSame(expected: 'outbound', actual: $saved[1]['direction']);
		$this->assertSame(expected: self::LEAD, actual: $saved[1]['lead']);
		$this->assertSame(expected: self::CLIENT, actual: $saved[1]['client']);
		$this->assertSame(expected: self::CONTACT, actual: $saved[1]['contact']);
		$this->assertSame(expected: 'Reminder for quote OFF-2026-0141 sent to kees@degraaf.example.', actual: $saved[1]['description']);
	}//end testAReminderMailsTheContactAndIsLogged()

	/**
	 * Without a recipient nothing is mailed; a failed mail logs nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-a-reminder-about-a-sent-quote-is-mailed-and-logged-req-qslice-005
	 */
	public function testAReminderWithoutRecipientOrMail(): void {
		$this->tickets->expects($this->never())->method('save');
		$this->mailer->method('sendReminder')->willReturn(false);

		try {
			$this->sender()->remind(leadId: self::LEAD, lead: self::lead(), quote: ['number' => 'OFF-2026-0141']);
			$this->fail(message: 'A failed reminder mail must be refused.');
		} catch (QuoteRefusedException $e) {
			$this->assertSame(expected: 502, actual: $e->getStatus());
		}

		$this->readable[self::CONTACT]['email'] = '';
		$this->readable[self::CLIENT]['email']  = '';
		try {
			$this->sender()->remind(leadId: self::LEAD, lead: self::lead(), quote: ['number' => 'OFF-2026-0141']);
			$this->fail(message: 'A reminder without a recipient must be refused.');
		} catch (QuoteRefusedException $e) {
			$this->assertSame(expected: 422, actual: $e->getStatus());
		}
	}//end testAReminderWithoutRecipientOrMail()
	/**
	 * A reminder takes the quote's title when it has no number, reads party
	 * ids given as objects, ignores a date that is not a string, and still
	 * answers when its contact moment cannot be saved.
	 *
	 * @return void
	 */
	public function testAReminderSurvivesAnUnsavedContactMoment(): void {
		$this->mailer->expects($this->once())->method('sendReminder')
			->with(
				['email' => 'kees@degraaf.example', 'name' => 'Kees Bakker', 'source' => 'contact'],
				'Offerte nieuw kantoor',
				'',
				'2026-12-28'
			)
			->willReturn(true);
		$this->tickets->method('save')->willThrowException(new \RuntimeException('ticket store down'));

		$result = $this->sender()->remind(
			leadId: self::LEAD,
			lead: ['id' => self::LEAD, 'contact' => ['id' => self::CONTACT], 'client' => '  '],
			quote: ['title' => ' Offerte nieuw kantoor ', 'sentAt' => 1764324000, 'expiresAt' => '2026-12-28T00:00:00+00:00']
		);

		$this->assertSame(expected: 'Offerte nieuw kantoor', actual: $result['number']);
		$this->assertNull($result['contactMomentId']);
	}//end testAReminderSurvivesAnUnsavedContactMoment()

	/**
	 * An unreadable client is left out, a line without a product is kept as
	 * it is, and a saved contact moment without an id answers no id.
	 *
	 * @return void
	 */
	public function testAnUnreadableClientAndAProductlessLine(): void {
		unset($this->readable[self::CLIENT]);
		$this->arrayRows = true;
		$this->lines[] = ['name' => 'Reiskosten', 'quantity' => 1, 'unitPrice' => 50, 'total' => 50];
		$this->numbers->method('next')->willReturn('OFF-2026-0043');
		$this->filinqRenders();
		$this->mailer->method('send')->willReturn(true);

		$saved = null;
		$this->tickets->method('save')->willReturnCallback(
			static function (string $ticketType, array $payload) use (&$saved): object {
				$saved = $payload;
				return new \stdClass();
			}
		);

		$result = $this->sender()->send(leadId: self::LEAD, lead: self::lead(), templateId: 'tpl-q', validUntil: '2026-12-17');

		$this->assertArrayNotHasKey(key: 'client', array: $saved);
		$this->assertSame(expected: self::CONTACT, actual: $saved['contact']);
		$this->assertSame(expected: 'contact', actual: $result['recipient']['source']);
		$this->assertNull($result['contactMomentId']);
	}//end testAnUnreadableClientAndAProductlessLine()
	/**
	 * Ahmed's quote as board DocOfferte prints it: the open salesQuote's title, version, adviser and
	 * 30/70 term become quote metadata and two instalments; the person client's first name greets;
	 * the address and the sender come along, and an empty IBAN is left out.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
	 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-a-payment-term-in-percentages-is-printed-as-instalments-req-qpdf-002
	 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-sender-comes-from-the-administration-s-settings-req-qpdf-003
	 */
	public function testTheTemplateGetsWhatTheBoardPrints(): void {
		$this->readable[self::CLIENT] = [
			'name'    => 'Ahmed Benali',
			'type'    => 'person',
			'email'   => 'ahmed@example.nl',
			'address' => 'Molenstraat 3, 1234 AB Zuidwaard',
		];
		unset($this->readable[self::CONTACT]);
		$this->readable[self::ADVICE]['vatClass'] = 'zero';
		$this->lines       = [
			['name' => 'Zonnepaneel 430 Wp', 'product' => self::ADVICE, 'quantity' => 12, 'unitPrice' => 215, 'vatRate' => 0, 'total' => 2580, 'notes' => 'Full black'],
			['name' => 'Omvormer 5 kW', 'quantity' => 1, 'unitPrice' => 1150, 'vatRate' => 0, 'total' => 1150],
			['name' => 'Montage per paneel', 'quantity' => 12, 'unitPrice' => 85, 'vatRate' => 0, 'total' => 1020],
		];
		$this->salesQuotes = [
			['title' => 'Oud voorstel', 'status' => 'rejected', 'version' => 3, 'assignee' => 'sanne'],
			['title' => 'Zonnepanelen Molenstraat 3', 'status' => 'sent', 'version' => 1, 'assignee' => 'joost', 'paymentTerm' => '30% bij opdracht, 70% na oplevering'],
		];
		$this->company     = [
			'receipt_company_name'     => 'Zuidwaard Installatietechniek',
			'receipt_company_street'   => 'Havenweg 12',
			'receipt_company_postcode' => '1234 ZW',
			'receipt_company_city'     => 'Zuidwaard',
			'receipt_company_kvk'      => '90614233',
			'receipt_company_vat'      => 'NL000000000B01',
			'receipt_company_iban'     => '',
		];
		$this->numbers->method('next')->willReturn('OFF-2026-0141');
		$this->mailer->method('send')->willReturn(true);
		$this->tickets->method('save')->willReturn(new ObjectEntity());

		$data = null;
		$this->letters->method('renderInto')->willReturnCallback(
			static function (string $templateId, array $dataRefs, array $output) use (&$data): array {
				$data = $output['adHocData'];
				return ['content' => '%PDF-1.7 quote', 'fileId' => 1, 'path' => '/x.pdf', 'warnings' => []];
			}
		);

		$lead = ['id' => self::LEAD, 'title' => 'Twaalf zonnepanelen Molenstraat 3', 'client' => self::CLIENT, 'assignee' => 'sanne'];
		$this->sender()->send(leadId: self::LEAD, lead: $lead, templateId: 'quote-zuidwaard', validUntil: '2027-01-04');

		$this->assertSame(expected: 'Zonnepanelen Molenstraat 3', actual: $data['quote']['title']);
		$this->assertSame(expected: 1, actual: $data['quote']['version']);
		$this->assertSame(expected: 'Joost Hermans', actual: $data['quote']['adviser']);
		$this->assertSame(expected: 'Ahmed', actual: $data['quote']['recipient']['salutationName']);
		$this->assertSame(expected: ['Molenstraat 3', '1234 AB Zuidwaard'], actual: $data['quote']['recipient']['address']);
		$this->assertSame(expected: 'ahmed@example.nl', actual: $data['quote']['recipient']['email']);
		$this->assertSame(expected: ['Full black', '', ''], actual: array_column($data['lines'], 'description'));
		$this->assertSame(expected: 4750.0, actual: $data['totals']['totalInclVat']);
		$this->assertSame(expected: ['0%'], actual: array_column($data['totals']['rates'], 'label'));
		$this->assertSame(
			expected: [
				['percent' => 30.0, 'moment' => 'bij opdracht', 'amount' => 1425.0],
				['percent' => 70.0, 'moment' => 'na oplevering', 'amount' => 3325.0],
			],
			actual: $data['instalments']
		);
		$this->assertSame(expected: '30% bij opdracht, 70% na oplevering', actual: $data['paymentTermText']);
		$this->assertSame(
			expected: [
				'name'         => 'Zuidwaard Installatietechniek',
				'kvk'          => '90614233',
				'vatNumber'    => 'NL000000000B01',
				'address'      => 'Havenweg 12, 1234 ZW Zuidwaard',
				'street'       => 'Havenweg 12',
				'postcodeCity' => '1234 ZW Zuidwaard',
			],
			actual: $data['sender']
		);
	}//end testTheTemplateGetsWhatTheBoardPrints()

	/**
	 * Without a salesQuote the lead's title, version 1 and the lead's assignee (by id when unknown)
	 * fill in; the contact's first name greets; a term in words gives no instalments; the admin's
	 * one-line address wins and an IBAN is passed on.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
	 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-sender-comes-from-the-administration-s-settings-req-qpdf-003
	 */
	public function testWithoutASalesQuoteTheLeadFillsIn(): void {
		$this->salesQuotes = [['title' => 'Akkoord', 'status' => 'accepted', 'paymentTerm' => '50% nu, 50% later']];
		$this->company     = [
			'receipt_company_name'    => 'Bakkerij Advies',
			'receipt_company_address' => 'Postbus 1, 9999 AA Ergens',
			'receipt_company_street'  => 'ignored 1',
			'receipt_company_iban'    => 'NL91ABNA0417164300',
		];
		$this->numbers->method('next')->willReturn('OFF-2026-0042');
		$this->mailer->method('send')->willReturn(true);
		$this->tickets->method('save')->willReturn(new ObjectEntity());

		$data = null;
		$this->letters->method('renderInto')->willReturnCallback(
			static function (string $templateId, array $dataRefs, array $output) use (&$data): array {
				$data = $output['adHocData'];
				return ['content' => '%PDF-1.7 quote', 'fileId' => 1, 'path' => '/x.pdf', 'warnings' => []];
			}
		);

		$this->sender()->send(leadId: self::LEAD, lead: self::lead(), templateId: 'tpl-q', validUntil: '2026-12-17');

		$this->assertSame(expected: 'Nieuw kantoor', actual: $data['quote']['title']);
		$this->assertSame(expected: 1, actual: $data['quote']['version']);
		$this->assertSame(expected: 'sanne', actual: $data['quote']['adviser']);
		$this->assertSame(expected: 'Kees', actual: $data['quote']['recipient']['salutationName']);
		$this->assertSame(expected: [], actual: $data['quote']['recipient']['address']);
		$this->assertSame(expected: [], actual: $data['instalments']);
		$this->assertSame(expected: '', actual: $data['paymentTermText']);
		$this->assertSame(
			expected: ['name' => 'Bakkerij Advies', 'iban' => 'NL91ABNA0417164300', 'address' => 'Postbus 1, 9999 AA Ergens'],
			actual: $data['sender']
		);
	}//end testWithoutASalesQuoteTheLeadFillsIn()

	/**
	 * Without a configured salesQuote schema no quote is read: the lead's own
	 * title and adviser fill the document, though an open quote exists.
	 *
	 * @return void
	 */
	public function testWithoutASalesQuoteSchemaNoQuoteIsRead(): void {
		$this->salesQuoteSchema = '';
		$this->salesQuotes      = [['title' => 'Zonnepanelen', 'status' => 'sent', 'version' => 4, 'assignee' => 'joost']];
		$this->numbers->method('next')->willReturn('OFF-2026-0043');
		$this->mailer->method('send')->willReturn(true);
		$this->tickets->method('save')->willReturn(new ObjectEntity());

		$data = null;
		$this->letters->method('renderInto')->willReturnCallback(
			static function (string $templateId, array $dataRefs, array $output) use (&$data): array {
				$data = $output['adHocData'];
				return ['content' => '%PDF-1.7 quote', 'fileId' => 1, 'path' => '/x.pdf', 'warnings' => []];
			}
		);

		$this->sender()->send(leadId: self::LEAD, lead: self::lead(), templateId: 'tpl-q', validUntil: '2026-12-17');

		$this->assertSame(expected: 'Nieuw kantoor', actual: $data['quote']['title']);
		$this->assertSame(expected: 1, actual: $data['quote']['version']);
		$this->assertSame(expected: 'sanne', actual: $data['quote']['adviser']);
		$this->assertSame(
			expected: [],
			actual: array_filter($this->lineQueries, static fn (array $query): bool => ($query['filters']['schema'] ?? null) === ''),
			message: 'no query runs against an unconfigured schema'
		);
	}//end testWithoutASalesQuoteSchemaNoQuoteIsRead()
}//end class
