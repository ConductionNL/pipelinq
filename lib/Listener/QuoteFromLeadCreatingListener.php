<?php

/**
 * Pipelinq QuoteFromLeadCreatingListener.
 *
 * A quote made on a lead takes the lead's client and contact before it is
 * stored, so a quote made from the lead page (which only passes the lead and
 * its title) names the client it is for and the contact who receives it.
 * A client or contact the quote already carries is kept.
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
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-entity-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\MainRegisterReaderInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Override;
use Psr\Container\ContainerInterface;

/**
 * Fills a new quote's client and contact from its lead.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-entity-enterprise
 */
class QuoteFromLeadCreatingListener implements IEventListener {
	/**
	 * The quote fields a lead hands on.
	 *
	 * @var string[]
	 */
	private const INHERITED = ['client', 'contact'];

	/**
	 * Constructor.
	 *
	 * The lead reader is resolved from the container only for a quote that
	 * needs its lead read: this listener runs on every object create of every
	 * app, and building the reader (and OpenRegister's object service behind
	 * it) for the rest is work nobody asked for.
	 *
	 * @param IAppConfig         $appConfig Reads the salesQuote schema id.
	 * @param ContainerInterface $container Resolves the lead reader on first use.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The data of the quote this event creates, or null for any other event.
	 *
	 * @param ObjectCreatingEvent $event The event.
	 *
	 * @return array|null The quote's data with the data other listeners modified.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-entity-enterprise
	 */
	private function creatingQuote(ObjectCreatingEvent $event): ?array {
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'salesQuote_schema', '');
		$entity = $event->getObject();
		if ($schema === '' || (string)$entity->getSchema() !== $schema) {
			return null;
		}

		return array_merge((array)$entity->getObject(), (array)$event->getModifiedData());
	}//end creatingQuote()

	/**
	 * Fill the client and contact of a quote that is being created on a lead.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-entity-enterprise
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectCreatingEvent) === false) {
			return;
		}

		$quote = $this->creatingQuote(event: $event);
		if ($quote === null) {
			return;
		}

		$fill = $this->fillFromLead(quote: $quote);
		if ($fill !== []) {
			// Merge, never replace: another listener may already have modified the data.
			$event->setModifiedData(array_merge((array)$event->getModifiedData(), $fill));
		}
	}//end handle()

	/**
	 * The fields of the quote's lead that fill what the quote leaves empty.
	 *
	 * @param array $quote The quote's data.
	 *
	 * @return array The field values to add, empty when nothing is to fill.
	 */
	private function fillFromLead(array $quote): array {
		$missing = array_values(
			array_filter(self::INHERITED, static fn (string $field): bool => self::isEmpty(value: $quote[$field] ?? null))
		);
		$leadId  = trim((string)($quote['lead'] ?? ''));
		if ($missing === [] || $leadId === '' || is_string($quote['lead']) === false) {
			return [];
		}

		// Reads the lead as the user who makes the quote.
		$leads = $this->container->get(MainRegisterReaderInterface::class);
		$lead  = $leads->findAsCaller(schemaKey: 'lead', id: $leadId);

		if ($lead === null) {
			return [];
		}

		return self::pick(lead: $lead, fields: $missing);
	}//end fillFromLead()

	/**
	 * The non-empty values of the given fields of a lead.
	 *
	 * @param array $lead   The lead's data.
	 * @param array $fields The fields to take.
	 *
	 * @return array The field values.
	 */
	private static function pick(array $lead, array $fields): array {
		$fill = [];
		foreach ($fields as $field) {
			if (self::isEmpty(value: $lead[$field] ?? null) === false) {
				$fill[$field] = $lead[$field];
			}
		}

		return $fill;
	}//end pick()

	/**
	 * Whether a reference is unset.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for null, an empty string or an empty array.
	 */
	private static function isEmpty(mixed $value): bool {
		return $value === null || $value === '' || $value === [];
	}//end isEmpty()
}//end class
