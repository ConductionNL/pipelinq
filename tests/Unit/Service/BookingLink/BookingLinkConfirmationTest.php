<?php

/**
 * Unit tests for BookingLinkConfirmation.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\BookingLink
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\BookingLink;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Pipelinq\Service\BookingLink\BookingLinkChoices;
use OCA\Pipelinq\Service\BookingLink\BookingLinkConfirmation;
use OCA\Pipelinq\Service\BookingLink\BookingLinkOwner;
use OCA\Pipelinq\Service\BookingLink\BookingLinkText;
use OCP\IConfig;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Mail\IAttachment;
use OCP\Mail\IMailer;
use OCP\Mail\IMessage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

use PHPUnit\Framework\Attributes\UsesClass;
/**
 * The confirmation mails to the booker and the owner of a booking link.
 *
 * @spec openspec/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
 */
#[CoversClass(BookingLinkConfirmation::class)]
#[CoversClass(BookingLinkText::class)]
#[UsesClass(\OCA\Pipelinq\Service\BookingLink\BookingLinkChoices::class)]
#[UsesClass(\OCA\Pipelinq\Service\BookingLink\BookingLinkOwner::class)]
class BookingLinkConfirmationTest extends TestCase {

	/**
	 * The mails the mailer was asked to send: per mail its fields.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $sent = [];

	/**
	 * The attachment made: data, file name and content type.
	 *
	 * @var array<int, string>
	 */
	private array $attachment = [];

	/**
	 * The messages made, in the order made.
	 *
	 * @var array<int, IMessage>
	 */
	private array $messages = [];

	/**
	 * Pieter's email address.
	 *
	 * @var string
	 */
	private string $ownerEmail = 'pieter@zuiddrecht.nl';

	/**
	 * Whether the mailer fails every send.
	 *
	 * @var boolean
	 */
	private bool $failing = false;

	/**
	 * Sanne's booking on Tuesday 17 November 2026, 10:30 to 11:00 in Amsterdam.
	 *
	 * @return array<string, mixed> The booking.
	 */
	private static function sanne(): array {
		return [
			'start' => new DateTimeImmutable('2026-11-17T10:30:00+01:00'),
			'end' => new DateTimeImmutable('2026-11-17T11:00:00+01:00'),
			'name' => 'Sanne Visser',
			'email' => 'sanne@example.org',
			'channel' => 'phone',
			'subject' => 'Quote Kerkstraat 12',
		];
	}//end sanne()

	/**
	 * The confirmation over a recording mailer and Pieter as the owner.
	 *
	 * @param LoggerInterface|null $logger The logger.
	 *
	 * @return BookingLinkConfirmation The confirmation.
	 */
	private function confirmation(?LoggerInterface $logger=null): BookingLinkConfirmation {
		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getUserValue')->willReturnCallback(
			static fn (string $uid, string $app, string $key, string $default = ''): string => match ($app . '/' . $key) {
				'core/timezone' => 'Europe/Amsterdam',
				default => $default,
			}
		);

		$pieter = $this->createMock(originalClassName: IUser::class);
		$pieter->method('getEMailAddress')->willReturnCallback(fn (): ?string => $this->ownerEmail);
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('get')->willReturnMap([['pieter', $pieter]]);
		$users->method('getDisplayName')->willReturnMap([['pieter', 'Pieter Jansen']]);

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		$l10n->method('l')->willReturnCallback(
			static fn (string $type, DateTimeInterface $date, array $options = []): string => $date->format('l j F Y')
		);
		$factory = $this->createMock(originalClassName: IFactory::class);
		$factory->method('getUserLanguage')->willReturn('nl');
		$factory->method('get')->willReturn($l10n);

		$urls = $this->createMock(originalClassName: IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturnCallback(
			static fn (string $route, array $parameters): string => 'https://cloud.example/' . $route . '/' . $parameters['token'] . '/' . $parameters['ref']
		);

		return new BookingLinkConfirmation(
			mailer: $this->mailer(),
			owners: new BookingLinkOwner(config: $config, users: $users, l10n: $factory, choices: new BookingLinkChoices(config: $config)),
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class)),
			urls: $urls
		);
	}//end confirmation()

	/**
	 * A mailer whose messages record what they are given.
	 *
	 * @return IMailer The mailer.
	 */
	private function mailer(): IMailer {
		$mailer = $this->createMock(originalClassName: IMailer::class);
		$mailer->method('createMessage')->willReturnCallback(
			function (): IMessage {
				$index = count($this->sent);
				$this->sent[$index] = ['sent' => false];
				$message = $this->createMock(originalClassName: IMessage::class);
				$fields = ['setTo' => 'to', 'setReplyTo' => 'replyTo', 'setSubject' => 'subject', 'setPlainBody' => 'body', 'attach' => 'attachment'];
				foreach ($fields as $method => $field) {
					$message->method($method)->willReturnCallback(
						function (mixed $value) use ($index, $field, $message): IMessage {
							$this->sent[$index][$field] = $value;
							return $message;
						}
					);
				}

				$this->messages[$index] = $message;
				return $message;
			}
		);
		$mailer->method('createAttachment')->willReturnCallback(
			function (string $data, string $filename, string $contentType): IAttachment {
				$attachment = $this->createMock(originalClassName: IAttachment::class);
				$this->attachment = [$data, $filename, $contentType];
				return $attachment;
			}
		);
		$mailer->method('send')->willReturnCallback(
			function (IMessage $message): array {
				if ($this->failing === true) {
					throw new RuntimeException('SMTP down');
				}

				$this->sent[array_search(needle: $message, haystack: $this->messages, strict: true)]['sent'] = true;

				return [];
			}
		);

		return $mailer;
	}//end mailer()

	/**
	 * The booker gets the moment, how and what about, with the invitation; the owner is told who booked.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testBothSidesGetTheirConfirmation(): void {
		$this->confirmation()->confirm(owner: 'pieter', booking: self::sanne(), ics: 'BEGIN:VCALENDAR');

		[$booker, $owner] = [$this->sent[0], $this->sent[1]];
		$this->assertTrue(condition: $booker['sent']);
		$this->assertSame(expected: ['sanne@example.org' => 'Sanne Visser'], actual: $booker['to']);
		$this->assertSame(expected: ['pieter@zuiddrecht.nl' => 'Pieter Jansen'], actual: $booker['replyTo']);
		$this->assertSame(expected: 'Your appointment with Pieter Jansen', actual: $booker['subject']);
		$this->assertSame(
			expected: "Your appointment with Pieter Jansen is booked.\n\n"
				. "When: Tuesday 17 November 2026, 10:30 to 11:00 (Europe/Amsterdam)\nHow: phone call\nAbout: Quote Kerkstraat 12\n\n"
				. 'The invitation is attached, so you can add the appointment to your calendar.',
			actual: $booker['body']
		);
		$this->assertSame(expected: ['BEGIN:VCALENDAR', BookingLinkConfirmation::INVITATION, 'text/calendar'], actual: $this->attachment);
		$this->assertArrayHasKey(key: 'attachment', array: $booker);

		$this->assertTrue(condition: $owner['sent']);
		$this->assertSame(expected: ['pieter@zuiddrecht.nl' => 'Pieter Jansen'], actual: $owner['to']);
		$this->assertSame(expected: ['sanne@example.org' => 'Sanne Visser'], actual: $owner['replyTo']);
		$this->assertSame(expected: 'Sanne Visser booked an appointment through your link', actual: $owner['subject']);
		$this->assertStringStartsWith(prefix: 'Sanne Visser (sanne@example.org) booked an appointment through your booking link.', string: $owner['body']);
		$this->assertStringContainsString(needle: 'When: Tuesday 17 November 2026, 10:30 to 11:00 (Europe/Amsterdam)', haystack: $owner['body']);
		$this->assertArrayNotHasKey(key: 'attachment', array: $owner);
	}//end testBothSidesGetTheirConfirmation()

	/**
	 * An owner without an email address gets no mail, and the booker's has no reply-to.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testAnOwnerWithoutAnAddressGetsNoMail(): void {
		$this->ownerEmail = '';
		$booking = ['channel' => '', 'subject' => ''] + self::sanne();

		$this->confirmation()->confirm(owner: 'pieter', booking: $booking, ics: 'BEGIN:VCALENDAR');

		$this->assertSame(expected: [0], actual: array_keys($this->sent));
		$this->assertArrayNotHasKey(key: 'replyTo', array: $this->sent[0]);
		$this->assertStringNotContainsString(needle: 'How:', haystack: $this->sent[0]['body']);
		$this->assertStringNotContainsString(needle: 'About:', haystack: $this->sent[0]['body']);
	}//end testAnOwnerWithoutAnAddressGetsNoMail()

	/**
	 * A mail that cannot be sent is logged and does not stop the other.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testAFailingMailIsLoggedAndNeverThrows(): void {
		$this->failing = true;
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->exactly(count: 2))->method('warning');

		$this->confirmation(logger: $logger)->confirm(owner: 'pieter', booking: self::sanne(), ics: 'BEGIN:VCALENDAR');

		$this->assertFalse(condition: $this->sent[0]['sent']);
		$this->assertFalse(condition: $this->sent[1]['sent']);
	}//end testAFailingMailIsLoggedAndNeverThrows()

	/**
	 * The booker's mail ends with the address of the page where they move or cancel the appointment.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testTheBookerGetsTheAddressToMoveOrCancel(): void {
		$ref = str_repeat('ab', 16);
		$this->confirmation()->confirm(owner: 'pieter', booking: ['token' => 'T0K3N', 'ref' => $ref] + self::sanne(), ics: 'BEGIN:VCALENDAR');

		$this->assertStringEndsWith(
			suffix: "\n\nTo move or cancel the appointment: https://cloud.example/" . BookingLinkConfirmation::MANAGE_ROUTE . '/T0K3N/' . $ref,
			string: $this->sent[0]['body']
		);
		$this->assertStringNotContainsString(needle: 'To move or cancel', haystack: $this->sent[1]['body']);
	}//end testTheBookerGetsTheAddressToMoveOrCancel()

	/**
	 * A cancellation tells the owner with the event as a METHOD:CANCEL and asks them to remove it from their calendar.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testTheOwnerIsToldOfACancellationWithTheEventToRemove(): void {
		$booking = [
			'start' => '2026-11-17T10:30:00+01:00',
			'end' => '2026-11-17T11:00:00+01:00',
			'name' => 'Sanne Visser',
			'channel' => 'phone',
			'subject' => 'Quote Kerkstraat 12',
			'uid' => 'evt-42',
		];

		$stamp = new DateTimeImmutable('2026-11-16T09:15:00+01:00');
		$this->assertTrue(condition: $this->confirmation()->cancelled(owner: 'pieter', booking: $booking, stamp: $stamp));

		$this->assertCount(expectedCount: 1, haystack: $this->sent);
		$mail = $this->sent[0];
		$this->assertTrue(condition: $mail['sent']);
		$this->assertSame(expected: ['pieter@zuiddrecht.nl' => 'Pieter Jansen'], actual: $mail['to']);
		$this->assertSame(expected: 'Sanne Visser cancelled the appointment booked through your link', actual: $mail['subject']);
		$this->assertSame(
			expected: "Sanne Visser cancelled the appointment booked through your booking link.\n\n"
				. "When: Tuesday 17 November 2026, 10:30 to 11:00 (Europe/Amsterdam)\nHow: phone call\nAbout: Quote Kerkstraat 12\n\n"
				. 'The appointment is still in your calendar: remove it from your calendar.',
			actual: $mail['body']
		);
		[$ics, $file, $type] = $this->attachment;
		$this->assertSame(expected: [BookingLinkConfirmation::CANCELLATION, 'text/calendar; method=CANCEL'], actual: [$file, $type]);
		$this->assertStringContainsString(needle: "METHOD:CANCEL\r\n", haystack: $ics);
		$this->assertStringContainsString(needle: "UID:evt-42\r\n", haystack: $ics);
		$this->assertStringContainsString(needle: "STATUS:CANCELLED\r\n", haystack: $ics);
		$this->assertStringContainsString(needle: "DTSTART:20261117T093000Z\r\nDTEND:20261117T100000Z\r\n", haystack: $ics);
		$this->assertStringContainsString(needle: "DTSTAMP:20261116T081500Z\r\n", haystack: $ics);
		$this->assertStringContainsString(needle: "SUMMARY:Meeting with Sanne Visser\r\n", haystack: $ics);
	}//end testTheOwnerIsToldOfACancellationWithTheEventToRemove()

	/**
	 * Without a known UID the mail goes without the file; an owner without an address gets no mail.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testACancellationWithoutUidOrAddress(): void {
		$booking = [
			'start' => '2026-11-17T10:30:00+01:00',
			'end' => '2026-11-17T11:00:00+01:00',
			'name' => 'Sanne',
			'channel' => '',
			'subject' => '',
			'uid' => '',
		];

		$stamp = new DateTimeImmutable('2026-11-16T09:15:00+01:00');
		$this->assertTrue(condition: $this->confirmation()->cancelled(owner: 'pieter', booking: $booking, stamp: $stamp));
		$this->assertArrayNotHasKey(key: 'attachment', array: $this->sent[0]);

		$this->sent = [];
		$this->ownerEmail = '';
		$this->assertFalse(condition: $this->confirmation()->cancelled(owner: 'pieter', booking: $booking, stamp: $stamp));
		$this->assertSame(expected: [], actual: $this->sent);
	}//end testACancellationWithoutUidOrAddress()

	/**
	 * Text in the cancellation is escaped as iCalendar text.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testTheCancellationEscapesItsText(): void {
		$moment = new DateTimeImmutable('2026-11-17T10:30:00+01:00');
		$ics = BookingLinkConfirmation::cancellationIcs(
			event: ['uid' => 'u', 'start' => $moment, 'end' => $moment, 'summary' => "A, B; C\\D\nE"],
			stamp: $moment
		);

		$this->assertStringContainsString(needle: "SUMMARY:A\\, B\\; C\\\\D\\nE\r\n", haystack: $ics);
		$this->assertStringStartsWith(prefix: "BEGIN:VCALENDAR\r\nVERSION:2.0\r\n", string: $ics);
		$this->assertStringEndsWith(suffix: "END:VEVENT\r\nEND:VCALENDAR\r\n", string: $ics);
	}//end testTheCancellationEscapesItsText()
}//end class
