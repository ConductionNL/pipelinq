<?php

/**
 * Unit tests for the small value classes the SMS, WhatsApp, SLA, payment, CTI,
 * search-console, form-check and portal-login code pass around.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Carriers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Carriers;

use DateTimeImmutable;
use Error;
use OCA\Pipelinq\Service\Cti\Adapter\OriginateEndpoint;
use OCA\Pipelinq\Service\Cti\Adapter\OriginateRequest;
use OCA\Pipelinq\Service\Payment\PaymentStart;
use OCA\Pipelinq\Service\Portal\PortalClient;
use OCA\Pipelinq\Service\Portal\PortalLoginRun;
use OCA\Pipelinq\Service\Provider\SmsInbound;
use OCA\Pipelinq\Service\Provider\SmsMessage;
use OCA\Pipelinq\Service\Provider\SmsSendFailure;
use OCA\Pipelinq\Service\Provider\WhatsAppInbound;
use OCA\Pipelinq\Service\SearchConsole\ImportWindow;
use OCA\Pipelinq\Service\SearchConsole\SearchConsoleRead;
use OCA\Pipelinq\Service\Sla\SlaBreachEvent;
use OCA\Pipelinq\Service\Sla\SlaEscalation;
use OCA\Pipelinq\Service\Sla\SlaHeat;
use OCA\Pipelinq\Service\Sla\SlaPause;
use OCA\Pipelinq\Service\Sla\SlaTrackedObject;
use OCA\Pipelinq\Service\WebForm\WriteCheck;
use PHPUnit\Framework\TestCase;

/**
 * Each carrier keeps what it was built with and refuses to be changed after.
 */
class ValueCarriersRn2Test extends TestCase {

	/**
	 * An inbound SMS keeps provider, contact, sender and text, and is read-only.
	 *
	 * @return void
	 */
	public function testSmsInboundKeepsItsFieldsAndIsReadOnly(): void {
		$sms = new SmsInbound(providerId: 'p-1', contactId: '', from: '+31612345678', body: 'Hallo');

		$this->assertSame('p-1', $sms->providerId);
		$this->assertSame('', $sms->contactId, 'an unknown number has an empty contact id');
		$this->assertSame('+31612345678', $sms->from);
		$this->assertSame('Hallo', $sms->body);

		$this->expectException(Error::class);
		$sms->body = 'changed';
	}//end testSmsInboundKeepsItsFieldsAndIsReadOnly()

	/**
	 * A WhatsApp inbound message keeps the matched provider row as given.
	 *
	 * @return void
	 */
	public function testWhatsAppInboundKeepsTheProviderRow(): void {
		$row = ['id' => 'row-1', 'phoneNumberId' => '123'];
		$in  = new WhatsAppInbound(contactId: 'c-1', from: '+31611111111', body: 'Hi', providerRow: $row);

		$this->assertSame('c-1', $in->contactId);
		$this->assertSame('+31611111111', $in->from);
		$this->assertSame('Hi', $in->body);
		$this->assertSame($row, $in->providerRow);
	}//end testWhatsAppInboundKeepsTheProviderRow()

	/**
	 * A failed SMS send names the message, the provider and the error, and is read-only.
	 *
	 * @return void
	 */
	public function testSmsSendFailureNamesMessageProviderAndError(): void {
		$message = new SmsMessage(contactId: 'c-1', toNumber: '+31622222222', body: 'Test', context: ['k' => 'v']);
		$failure = new SmsSendFailure(message: $message, providerId: '', error: 'all providers missed');

		$this->assertSame($message, $failure->message);
		$this->assertSame('', $failure->providerId, 'empty when every provider missed');
		$this->assertSame('all providers missed', $failure->error);

		$this->expectException(Error::class);
		$failure->error = 'changed';
	}//end testSmsSendFailureNamesMessageProviderAndError()

	/**
	 * A breach event carries the escalation, the heat and the notified actors.
	 *
	 * @return void
	 */
	public function testSlaBreachEventCarriesEscalationHeatAndActors(): void {
		$escalation = new SlaEscalation(
			policy: ['id' => 'pol-1'],
			object: new SlaTrackedObject(type: 'ticket', id: 't-1'),
			step: ['channel' => 'email', 'notify' => 'manager', 'templateId' => ' tpl-9 '],
			level: 2,
		);
		$heat  = new SlaHeat(consumed: 0.95, hottestKind: '');
		$event = new SlaBreachEvent(escalation: $escalation, heat: $heat, actors: ['alice', 'bob']);

		$this->assertSame($escalation, $event->escalation);
		$this->assertSame($heat, $event->heat);
		$this->assertSame(['alice', 'bob'], $event->actors);
		$this->assertSame('email', $event->escalation->channel());
		$this->assertSame('manager', $event->escalation->notify());
		$this->assertSame('tpl-9', $event->escalation->templateId(), 'the template id is trimmed');
		$this->assertSame('resolution', $event->heat->kind(), 'an empty hottest kind reads as resolution');
	}//end testSlaBreachEventCarriesEscalationHeatAndActors()

	/**
	 * A pause keeps both instants and the holiday calendar.
	 *
	 * @return void
	 */
	public function testSlaPauseKeepsInstantsAndCalendar(): void {
		$from  = new DateTimeImmutable('2026-12-24 09:00:00');
		$until = new DateTimeImmutable('2026-12-28 09:00:00');
		$pause = new SlaPause(pausedAt: $from, resumedAt: $until, holidayCalendar: 'nl');

		$this->assertSame($from, $pause->pausedAt);
		$this->assertSame($until, $pause->resumedAt);
		$this->assertSame('nl', $pause->holidayCalendar);
		$this->assertGreaterThan($pause->pausedAt, $pause->resumedAt);
	}//end testSlaPauseKeepsInstantsAndCalendar()

	/**
	 * A payment start names the transaction, provider and method.
	 *
	 * @return void
	 */
	public function testPaymentStartNamesTransactionProviderAndMethod(): void {
		$start = new PaymentStart(transactionId: 'tx-1', providerName: 'mollie', paymentMethod: 'ideal');

		$this->assertSame('tx-1', $start->transactionId);
		$this->assertSame('mollie', $start->providerName);
		$this->assertSame('ideal', $start->paymentMethod);

		$this->expectException(Error::class);
		$start->providerName = 'other';
	}//end testPaymentStartNamesTransactionProviderAndMethod()

	/**
	 * An originate endpoint builds a request that points back at itself.
	 *
	 * @return void
	 */
	public function testOriginateEndpointBuildsARequestPointingBackAtIt(): void {
		$endpoint = new OriginateEndpoint(url: 'https://pbx.example/originate', callIdKeys: ['callId', 'id']);
		$request  = $endpoint->request(['from' => '100', 'to' => '200']);

		$this->assertInstanceOf(OriginateRequest::class, $request);
		$this->assertSame($endpoint, $request->endpoint);
		$this->assertSame(['from' => '100', 'to' => '200'], $request->options);
		$this->assertSame(['callId', 'id'], $request->endpoint->callIdKeys);
	}//end testOriginateEndpointBuildsARequestPointingBackAtIt()

	/**
	 * A search-console read pairs the token with a window whose days count back from its timestamp.
	 *
	 * @return void
	 */
	public function testSearchConsoleReadPairsTokenWithTheImportWindow(): void {
		$window = new ImportWindow(timestamp: strtotime('2026-12-27 12:00:00 UTC'), days: 7);
		$read   = new SearchConsoleRead(token: 'tok', window: $window);

		$this->assertSame('tok', $read->token);
		$this->assertSame($window, $read->window);
		$this->assertSame('2026-12-27', $read->window->lastDay());
		$this->assertSame('2026-12-20', $read->window->firstDay());
	}//end testSearchConsoleReadPairsTokenWithTheImportWindow()

	/**
	 * A form write check keeps the questions, and null when the form is unbound.
	 *
	 * @return void
	 */
	public function testWriteCheckKeepsQuestionsOrNull(): void {
		$questions = ['email' => ['type' => 'string']];
		$bound     = new WriteCheck(questions: $questions, named: true);
		$unbound   = new WriteCheck(questions: null, named: false);

		$this->assertSame($questions, $bound->questions);
		$this->assertTrue($bound->named);
		$this->assertNull($unbound->questions);
		$this->assertFalse($unbound->named);
	}//end testWriteCheckKeepsQuestionsOrNull()

	/**
	 * A portal login run starts without an account and lets the login fill it in.
	 *
	 * @return void
	 */
	public function testPortalLoginRunStartsEmptyAndTakesAnAccount(): void {
		$client = new PortalClient(ipHash: 'ip-hash', userAgentHash: 'ua-hash');
		$run    = new PortalLoginRun(tenantId: 'tenant-1', client: $client);

		$this->assertSame('tenant-1', $run->tenantId);
		$this->assertSame($client, $run->client);
		$this->assertSame([], $run->account);
		$this->assertSame('', $run->accountId);

		$run->account   = ['id' => 'a-1'];
		$run->accountId = 'a-1';
		$this->assertSame('a-1', $run->account['id']);
		$this->assertSame('a-1', $run->accountId);

		$this->expectException(Error::class);
		$run->tenantId = 'tenant-2';
	}//end testPortalLoginRunStartsEmptyAndTakesAnAccount()
}//end class
