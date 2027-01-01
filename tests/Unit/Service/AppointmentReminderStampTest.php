<?php

/**
 * The 24-hour booking reminder is an email with a reminderSentAt write-back.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\Pipelinq\Service\AppointmentEmailService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\UnsubscribeMail;
use OCA\Pipelinq\Tests\Unit\Support\FakeIntegriq;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Mail\IMailer;
use OCP\Mail\IMessage;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The reminder leaves through the mailer only, and stamps the booking once it was accepted.
 *
 * @spec openspec/specs/notifications-activity/spec.md#scenario-24-hour-booking-reminder-stays-imperative
 */
class AppointmentReminderStampTest extends TestCase {
	/**
	 * A service over a booking with a customer address, a mailer answering `$rejected`, and the saves it records.
	 *
	 * @param array<int, string> $rejected The addresses the mailer reports as failed.
	 * @param array<int, array<string, mixed>> $saved The booking saves, filled as they happen.
	 *
	 * @return AppointmentEmailService
	 */
	private function service(array $rejected, array &$saved): AppointmentEmailService {
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('configured');

		$objects = $this->createStub(ObjectServiceInterface::class);
		$row = ['customerId' => 'c1', 'startAt' => '2027-03-05T09:00:00+00:00', 'email' => 'klant@example.nl'];
		$entity = $this->createStub(ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn($row);
		$entity->method('getObject')->willReturn($row);
		$objects->method('find')->willReturn($entity);
		$objects->method('saveObject')->willReturnCallback(
			static function (mixed ...$args) use (&$saved, $entity): ObjectEntityInterface {
				$saved[] = (array)($args['object'] ?? $args[0]);
				return $entity;
			}
		);

		$mailer = $this->createStub(IMailer::class);
		$mailer->method('validateMailAddress')->willReturn(true);
		$mailer->method('createMessage')->willReturn($this->createStub(IMessage::class));
		$mailer->method('send')->willReturn($rejected);

		$l10n = $this->createStub(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$logger = $this->createStub(LoggerInterface::class);

		return new AppointmentEmailService(
			appConfig: $appConfig,
			mailer: $mailer,
			urlGenerator: $this->createStub(IURLGenerator::class),
			l10n: $l10n,
			logger: $logger,
			objectService: $objects,
			integriq: FakeIntegriq::client($appConfig, new FakeIntegriq()),
			unsubscribeMail: new UnsubscribeMail($this->createStub(ContainerInterface::class), $l10n, $logger),
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);
	}//end service()

	/**
	 * An accepted reminder writes reminderSentAt back on the booking, so the next cycle skips it.
	 *
	 * @return void
	 */
	public function testAnAcceptedReminderStampsTheBooking(): void {
		$saved = [];
		$this->assertTrue($this->service(rejected: [], saved: $saved)->sendReminder(bookingId: 'booking-1'));

		$this->assertCount(1, $saved, 'one write-back');
		$this->assertArrayHasKey('reminderSentAt', $saved[0]);
		$this->assertNotSame('', (string)$saved[0]['reminderSentAt']);
	}//end testAnAcceptedReminderStampsTheBooking()

	/**
	 * A reminder the mailer rejects leaves the booking unstamped, so the next cycle tries again.
	 *
	 * @return void
	 */
	public function testARejectedReminderLeavesTheBookingUnstamped(): void {
		$saved = [];
		$this->assertFalse($this->service(rejected: ['klant@example.nl'], saved: $saved)->sendReminder(bookingId: 'booking-1'));

		$this->assertSame([], $saved);
	}//end testARejectedReminderLeavesTheBookingUnstamped()
}//end class
