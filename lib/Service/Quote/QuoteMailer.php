<?php

/**
 * Pipelinq QuoteMailer.
 *
 * Mails a quote's PDF to its recipient through Nextcloud's mailer.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Quote
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-11-25-products-quote-from-lead/specs/product-catalog-quoting/spec.md#requirement-a-quote-is-sent-as-a-pdf-and-logged-req-qslice-002
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Quote;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\IL10N;
use OCP\Mail\IMailer;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The mail that carries a quote.
 *
 * @spec openspec/changes/archive/2026-11-25-products-quote-from-lead/specs/product-catalog-quoting/spec.md#requirement-a-quote-is-sent-as-a-pdf-and-logged-req-qslice-002
 */
class QuoteMailer {

	/**
	 * Constructor.
	 *
	 * @param IMailer         $mailer Nextcloud's mailer.
	 * @param IL10N           $l10n   The app's translations.
	 * @param LoggerInterface $logger Logger for a mail that did not go out.
	 */
	public function __construct(
		private readonly IMailer $mailer,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Mail the quote with its PDF attached.
	 *
	 * @param array{email: string, name: string} $recipient Who the quote goes to.
	 * @param SentQuote                          $quote     The quote's number, validity, total and PDF.
	 *
	 * @return bool True when the mailer accepted the message for every recipient.
	 *
	 * @spec openspec/changes/archive/2026-11-25-products-quote-from-lead/specs/product-catalog-quoting/spec.md#requirement-a-quote-is-sent-as-a-pdf-and-logged-req-qslice-002
	 */
	public function send(array $recipient, SentQuote $quote): bool {
		try {
			$message = $this->mailer->createMessage();
			$message->setTo(self::address(recipient: $recipient));
			$message->setSubject($this->l10n->t('Quote %s', [$quote->number]));
			$message->setPlainBody($this->body(quote: $quote));
			$message->attach($this->mailer->createAttachment($quote->content, $quote->filename, 'application/pdf'));

			return $this->mailer->send($message) === [];
		} catch (Throwable $e) {
			$this->logger->error(
				'Pipelinq: a quote was made but its mail did not go out',
				['app' => AppIdentity::APP_ID, 'quote' => $quote->number, 'exception' => $e->getMessage()]
			);
			return false;
		}
	}//end send()

	/**
	 * Mail a reminder about a sent quote that waits for the client (board
	 * zuidwaard/PqLead, "Herinnering sturen"). No attachment: the client has
	 * the quote already.
	 *
	 * @param array{email: string, name: string} $recipient  Who the quote went to.
	 * @param string                             $number     The quote number.
	 * @param string                             $sentAt     The day it was sent (Y-m-d), or ''.
	 * @param string                             $validUntil The last day it holds (Y-m-d), or ''.
	 *
	 * @return bool True when the mailer accepted the message for every recipient.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-a-reminder-about-a-sent-quote-is-mailed-and-logged-req-qslice-005
	 */
	public function sendReminder(array $recipient, string $number, string $sentAt, string $validUntil): bool {
		try {
			$message = $this->mailer->createMessage();
			$message->setTo(self::address(recipient: $recipient));
			$message->setSubject($this->l10n->t('Reminder: quote %s', [$number]));
			$message->setPlainBody($this->reminderBody(number: $number, sentAt: $sentAt, validUntil: $validUntil));

			return $this->mailer->send($message) === [];
		} catch (Throwable $e) {
			$this->logger->error(
				'Pipelinq: a quote reminder did not go out',
				['app' => AppIdentity::APP_ID, 'quote' => $number, 'exception' => $e->getMessage()]
			);
			return false;
		}
	}//end sendReminder()

	/**
	 * The reminder's plain-text body: which quote, when it was sent, until when it holds.
	 *
	 * @param string $number     The quote number.
	 * @param string $sentAt     The day it was sent (Y-m-d), or ''.
	 * @param string $validUntil The last day it holds (Y-m-d), or ''.
	 *
	 * @return string The body.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-a-reminder-about-a-sent-quote-is-mailed-and-logged-req-qslice-005
	 */
	public function reminderBody(string $number, string $sentAt, string $validUntil): string {
		$lines = [$this->l10n->t('We sent you quote %s.', [$number])];
		if ($sentAt !== '') {
			$lines = [$this->l10n->t('On %1$s we sent you quote %2$s.', [$sentAt, $number])];
		}

		if ($validUntil !== '') {
			$lines[] = $this->l10n->t('It is valid until %s.', [$validUntil]);
		}

		$lines[] = $this->l10n->t('Have you had a chance to look at it? Reply to this mail if you have any questions.');

		return implode(' ', $lines);
	}//end reminderBody()

	/**
	 * The plain-text body: the number, the total and how long the quote holds.
	 *
	 * @param SentQuote $quote The quote.
	 *
	 * @return string The body.
	 *
	 * @spec openspec/changes/archive/2026-11-25-products-quote-from-lead/specs/product-catalog-quoting/spec.md#requirement-a-quote-is-sent-as-a-pdf-and-logged-req-qslice-002
	 */
	public function body(SentQuote $quote): string {
		return $this->l10n->t(
			'Please find attached quote %1$s, for a total of EUR %2$s including VAT. It is valid until %3$s.',
			[$quote->number, number_format($quote->totalInclVat, 2, '.', ''), $quote->validUntil]
		);
	}//end body()

	/**
	 * The mailer's address form: the email, with the name when there is one.
	 *
	 * @param array{email: string, name: string} $recipient The recipient.
	 *
	 * @return array<int|string, string> The address.
	 */
	private static function address(array $recipient): array {
		if ($recipient['name'] === '') {
			return [$recipient['email']];
		}

		return [$recipient['email'] => $recipient['name']];
	}//end address()
}//end class
