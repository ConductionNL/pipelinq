<?php

/**
 * Unit tests for the signed reschedule/cancel links in appointment emails.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/appointment-booking/spec.md#req-apt-005
 * @spec openspec/specs/appointment-booking/spec.md#req-apt-007
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\AppointmentEmailService;
use OCA\Pipelinq\Service\IntegriqConsentClient;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\UnsubscribeMail;
use OCA\Pipelinq\Tests\Unit\Support\RecordingMessage;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Mail\IAttachment;
use OCP\Mail\IMailer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The confirmation and the reminder carry HMAC-signed links that expire after 30 days.
 */
#[CoversClass(\OCA\Pipelinq\Service\AppointmentEmailService::class)]
#[UsesClass(\OCA\Pipelinq\Service\UnsubscribeMail::class)]
#[UsesClass(\OCA\Pipelinq\Service\Consent\ConsentAsk::class)]
#[UsesClass(\OCA\Pipelinq\Util\NullablePayloadToArray::class)]
#[UsesClass(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesClass(\OCA\Pipelinq\Util\ObjectToPlainArray::class)]
#[UsesClass(\OCA\Pipelinq\Service\AppointmentMail::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesClass(\OCA\Pipelinq\Service\AppointmentIcs::class)]
class AppointmentEmailSignedLinksTest extends TestCase {

	/**
	 * The link secret the fake app config holds.
	 */
	private const SECRET = 'link-secret';

	/**
	 * Messages created by the mailer.
	 *
	 * @var array<int, RecordingMessage>
	 */
	private array $messages = [];

	/**
	 * Build the service under test over a one-booking fake register.
	 *
	 * @return AppointmentEmailService
	 */
	private function service(): AppointmentEmailService {
		$config = [
			'register' => 'reg-1',
			'booking_schema' => 'sch-booking',
			'service_schema' => 'sch-service',
			'contact_schema' => 'sch-contact',
			'resource_schema' => 'sch-resource',
			AppointmentEmailService::LINK_SECRET_KEY => self::SECRET,
		];
		$rows = [
			'b-1' => [
				'@self' => ['id' => 'b-1'],
				'customerId' => 'c-1',
				'serviceId' => 's-1',
				'startAt' => '2026-10-06T09:00:00Z',
				'endAt' => '2026-10-06T09:30:00Z',
			],
			'c-1' => ['email' => 'jan@example.nl', 'fullName' => 'Jan Jansen'],
			's-1' => ['name' => 'Paspoort', 'price' => 0],
		];

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = '') => ($config[$key] ?? $default)
		);
		$urls = $this->createMock(originalClassName: IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturnCallback(static fn (string $url) => 'https://nc.example'.$url);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []) => vsprintf($text, $params));

		$mailer = $this->createMock(originalClassName: IMailer::class);
		$mailer->method('validateMailAddress')->willReturn(true);
		$mailer->method('send')->willReturn([]);
		$mailer->method('createAttachment')->willReturn($this->createMock(originalClassName: IAttachment::class));
		$mailer->method('createMessage')->willReturnCallback(
			function (): RecordingMessage {
				$message = new RecordingMessage();
				$this->messages[] = $message;
				return $message;
			}
		);

		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(
			function ($id) use ($rows) {
				$row = ($rows[(string)$id] ?? null);
				if ($row === null) {
					return null;
				}

				$entity = $this->createMock(originalClassName: ObjectEntityInterface::class);
				$entity->method('jsonSerialize')->willReturn($row);
				return $entity;
			}
		);
		$objects->method('saveObject')->willReturn($this->createMock(originalClassName: ObjectEntityInterface::class));

		$integriq = $this->createMock(originalClassName: IntegriqConsentClient::class);
		$integriq->method('decideOne')->willReturn(
			['send' => true, 'overridden' => false, 'code' => 'allowed', 'reason' => '', 'unsubscribe' => null]
		);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);

		return new AppointmentEmailService(
			appConfig: $appConfig,
			mailer: $mailer,
			urlGenerator: $urls,
			l10n: $l10n,
			logger: $logger,
			objectService: $objects,
			integriq: $integriq,
			unsubscribeMail: new UnsubscribeMail(container: $this->createMock(originalClassName: ContainerInterface::class), l10n: $l10n, logger: $logger),
			registerResolver: new RegisterResolverService(appConfig: $appConfig),);
	}//end service()

	/**
	 * Pull the signed token of one action's link out of a mail body.
	 *
	 * @param string $body   The plain mail body.
	 * @param string $action The link action, reschedule or cancel.
	 *
	 * @return array{0: string, 1: string, 2: int, 3: string} bookingId, action, expiresAt and signature.
	 */
	private function token(string $body, string $action): array {
		$pattern = '~https://nc\.example/index\.php/apps/pipelinq/portal/'.$action.'\?link=([^&\s]+)&bookingId=b-1~';
		$this->assertMatchesRegularExpression(pattern: $pattern, string: $body);
		preg_match(pattern: $pattern, subject: $body, matches: $match);
		$parts = explode(separator: '.', string: rawurldecode(string: $match[1]));
		$this->assertCount(expectedCount: 4, haystack: $parts);

		return [$parts[0], $parts[1], (int)$parts[2], $parts[3]];
	}//end token()

	/**
	 * Both deep links in the confirmation are HMAC-SHA256 signed and expire 30 days out.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md#req-apt-005
	 *
	 * @return void
	 */
	public function testConfirmationLinksAreHmacSignedAndExpireAfterThirtyDays(): void {
		$before = time();
		$this->assertTrue(condition: $this->service()->sendConfirmation(bookingId: 'b-1'));
		$after = time();

		foreach (['reschedule', 'cancel'] as $action) {
			[$bookingId, $linkAction, $expiresAt, $signature] = $this->token(body: $this->messages[0]->plain, action: $action);

			$this->assertSame(expected: 'b-1', actual: $bookingId);
			$this->assertSame(expected: $action, actual: $linkAction);
			$this->assertGreaterThanOrEqual(expected: ($before + (30 * 24 * 3600)), actual: $expiresAt);
			$this->assertLessThanOrEqual(expected: ($after + (30 * 24 * 3600)), actual: $expiresAt);
			$this->assertSame(
				expected: hash_hmac(algo: 'sha256', data: 'b-1.'.$action.'.'.$expiresAt, key: self::SECRET),
				actual: $signature
			);
		}
	}//end testConfirmationLinksAreHmacSignedAndExpireAfterThirtyDays()

	/**
	 * The reminder carries the same signed reschedule and cancel links as the confirmation.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md#req-apt-007
	 *
	 * @return void
	 */
	public function testReminderCarriesTheSameSignedLinksAsTheConfirmation(): void {
		$service = $this->service();
		$this->assertTrue(condition: $service->sendConfirmation(bookingId: 'b-1'));
		$this->assertTrue(condition: $service->sendReminder(bookingId: 'b-1'));
		$this->assertCount(expectedCount: 2, haystack: $this->messages);

		foreach (['reschedule', 'cancel'] as $action) {
			$confirmation = $this->token(body: $this->messages[0]->plain, action: $action);
			$reminder = $this->token(body: $this->messages[1]->plain, action: $action);

			$this->assertSame(expected: [$confirmation[0], $confirmation[1]], actual: [$reminder[0], $reminder[1]]);
			$this->assertSame(
				expected: hash_hmac(algo: 'sha256', data: 'b-1.'.$action.'.'.$reminder[2], key: self::SECRET),
				actual: $reminder[3]
			);
		}
	}//end testReminderCarriesTheSameSignedLinksAsTheConfirmation()
}//end class
