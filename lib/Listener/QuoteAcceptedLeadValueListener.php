<?php

/**
 * Pipelinq QuoteAcceptedLeadValueListener.
 *
 * A quote the client accepted (the lifecycle's accept, sent -> accepted)
 * sets its lead's value to the quote's subtotal, excluding VAT: the deal is
 * now worth what the client agreed to.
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

use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Listener\Support\ConfiguredSchemaObjectRead;
use OCA\Pipelinq\Listener\Support\ConfiguredSchemaObjectWrite;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Writes an accepted quote's subtotal on its lead as the lead's value.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management-enterprise
 */
class QuoteAcceptedLeadValueListener implements IEventListener {
	use ConfiguredSchemaObjectRead;
	use ConfiguredSchemaObjectWrite;

	/**
	 * The app-config key of the schema the listener reads and writes: the lead.
	 *
	 * @var string
	 */
	private const OBJECT_SCHEMA_KEY = 'lead_schema';

	/**
	 * Logged when the lead cannot be read.
	 *
	 * @var string
	 */
	private const FETCH_FAILURE_MESSAGE = 'Pipelinq: could not read the lead of an accepted quote';

	/**
	 * Logged when the lead's value cannot be written.
	 *
	 * @var string
	 */
	private const PERSIST_FAILURE_MESSAGE = 'Pipelinq: could not write an accepted quote\'s subtotal on its lead';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig         $appConfig App config, source of the schema ids.
	 * @param ContainerInterface $container Resolves OpenRegister's ObjectService.
	 * @param LoggerInterface    $logger    Logs a lead that cannot be read or written.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The data of the quote this event moved into `accepted`, or null for any other event.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return array|null The quote's data.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management-enterprise
	 */
	private function newlyAccepted(Event $event): ?array {
		if (($event instanceof ObjectUpdatedEvent) === false) {
			return null;
		}

		$entity = $event->getNewObject();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'salesQuote_schema', '');
		if ($schema === '' || (string)$entity->getSchema() !== $schema) {
			return null;
		}

		$quote = (array)$entity->getObject();
		$old   = (array)($event->getOldObject()?->getObject() ?? []);
		if ((string)($old['status'] ?? '') === 'accepted' || (string)($quote['status'] ?? '') !== 'accepted') {
			return null;
		}

		return $quote;
	}//end newlyAccepted()

	/**
	 * Handle an object-updated event: an accepted quote sets its lead's value.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management-enterprise
	 */
	#[Override]
	public function handle(Event $event): void {
		$quote = $this->newlyAccepted(event: $event);
		if ($quote === null) {
			return;
		}

		$leadId   = self::reference(value: $quote['lead'] ?? null);
		$subtotal = $quote['subtotal'] ?? null;
		if ($leadId === '' || is_numeric($subtotal) === false) {
			return;
		}

		$lead = $this->fetch(uuid: $leadId);
		if ($lead === null) {
			return;
		}

		$value = round((float)$subtotal, 2);
		if (is_numeric($lead['value'] ?? null) === true && round((float)$lead['value'], 2) === $value) {
			return;
		}

		$lead['value'] = $value;
		$this->persist(uuid: $leadId, data: $lead);
	}//end handle()

	/**
	 * The uuid of a reference: a plain id or an object carrying one.
	 *
	 * @param mixed $value The stored reference.
	 *
	 * @return string The uuid, or ''.
	 */
	private static function reference(mixed $value): string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? $value['uuid'] ?? '');
		}

		if (is_string($value) === false) {
			return '';
		}

		return trim($value);
	}//end reference()
}//end class
