<?php

/**
 * Pipelinq QuoteAcceptedContractListener.
 *
 * A quote the client accepted (the lifecycle's accept, sent -> accepted) is the
 * contract: this makes the salesContract from it through QuoteContract.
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
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-to-order-conversion-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\Quote\ContractSlaScope;
use OCA\Pipelinq\Service\Quote\QuoteContract;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Makes the contract of a newly accepted quote.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-to-order-conversion-enterprise
 */
class QuoteAcceptedContractListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param IAppConfig       $appConfig App config, source of the quote schema id.
	 * @param QuoteContract    $contracts Makes the contract.
	 * @param ContractSlaScope $slaScope  Puts the contract in its SLA policy's scope.
	 * @param LoggerInterface  $logger    Logs a contract that could not be made.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly QuoteContract $contracts,
		private readonly ContractSlaScope $slaScope,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle an object-updated event: a newly accepted quote becomes a contract.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @listener-placement inline correctness — the quote records its contract in the
	 * same request that accepted it, so the client's portal shows the contract on the
	 * next page load and a replayed accept finds the reference and makes none. Two
	 * bounded writes (the contract, the reference on the quote), no outbound call.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-to-order-conversion-enterprise
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectUpdatedEvent) === false) {
			return;
		}

		$entity = $event->getNewObject();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'salesQuote_schema', '');
		if ($schema === '' || (string) $entity->getSchema() !== $schema) {
			return;
		}

		$quote = (array) $entity->getObject();
		$old   = (array) ($event->getOldObject()?->getObject() ?? []);
		if (($old['status'] ?? '') === 'accepted' || $this->contracts->due(quote: $quote) === false) {
			return;
		}

		$quoteId = (string) $entity->getUuid();
		try {
			$contractId = $this->contracts->make(quoteId: $quoteId, quote: $quote);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Pipelinq: could not make the contract of an accepted quote',
				['exception' => $e->getMessage(), 'quote' => $quoteId]
			);
			return;
		}

		try {
			$this->slaScope->activate(quote: $quote, contractId: $contractId);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Pipelinq: the contract was made but its SLA policy was not scoped to it',
				['exception' => $e->getMessage(), 'quote' => $quoteId, 'contract' => $contractId]
			);
		}
	}//end handle()
}//end class
