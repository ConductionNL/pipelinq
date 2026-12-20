<?php

/**
 * Pipelinq QuoteSendDatesListener.
 *
 * A quote sent to the client (the lifecycle's send, draft -> sent) gets its
 * sent date and its expiry date: sent today, valid for the admin's number of
 * quote days (30 by default). A date the writer already gave is kept.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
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
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\Quote\QuoteSettings;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Override;

/**
 * Stamps sentAt and expiresAt when a quote moves from draft to sent.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management-enterprise
 */
class QuoteSendDatesListener implements IEventListener {
	/**
	 * Constructor.
	 *
	 * @param IAppConfig    $appConfig App config, source of the quote schema id.
	 * @param QuoteSettings $settings  How many days a quote holds.
	 * @param ITimeFactory  $time      The clock.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly QuoteSettings $settings,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * Handle an object-updating event: a sent quote gets its dates.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management-enterprise
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectUpdatingEvent) === false) {
			return;
		}

		$entity = $event->getNewObject();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'salesQuote_schema', '');
		if ($schema === '' || (string)$entity->getSchema() !== $schema) {
			return;
		}

		$data = array_merge((array)$entity->getObject(), (array)$event->getModifiedData());
		$old  = (array)($event->getOldObject()?->getObject() ?? []);
		if ((string)($old['status'] ?? '') !== 'draft' || (string)($data['status'] ?? '') !== 'sent') {
			return;
		}

		$dates  = [];
		$sentAt = self::day(value: $data['sentAt'] ?? null);
		if ($sentAt === null) {
			$sentAt = (new DateTimeImmutable('@'.$this->time->getTime()))
				->setTimezone(new DateTimeZone(date_default_timezone_get()))
				->setTime(0, 0);
			$dates['sentAt'] = $sentAt->format('Y-m-d');
		}

		if (self::day(value: $data['expiresAt'] ?? null) === null) {
			$dates['expiresAt'] = $sentAt->modify('+'.$this->settings->validDays().' days')->format('Y-m-d');
		}

		if ($dates === []) {
			return;
		}

		// Merge, never replace: another listener may already have modified the data.
		$event->setModifiedData(array_merge((array)$event->getModifiedData(), $dates));
	}//end handle()

	/**
	 * A stored date as a day, or null when there is none.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return DateTimeImmutable|null The day at midnight, or null.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DateTimeImmutable's factories are stdlib value-object constructors, not collaborators to inject.
	 */
	private static function day(mixed $value): ?DateTimeImmutable {
		if (is_string($value) === false || preg_match('/^\d{4}-\d{2}-\d{2}/', $value) !== 1) {
			return null;
		}

		$day = DateTimeImmutable::createFromFormat('!Y-m-d', substr($value, 0, 10));
		if ($day === false) {
			return null;
		}

		return $day;
	}//end day()
}//end class
