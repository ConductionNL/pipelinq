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

use OCA\OpenRegister\Contract\ObjectEntityInterface;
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
		$entity = $this->newlyAcceptedQuote(event: $event);
		if ($entity === null) {
			return;
		}

		$quote      = (array) $entity->getObject();
		$contractId = $this->makeContract(quoteId: (string) $entity->getUuid(), quote: $quote);
		if ($contractId !== null) {
			$this->scopeSla(quote: $quote, contractId: $contractId);
		}
	}//end handle()

	/**
	 * Make the contract of the quote, or log why it could not be made.
	 *
	 * @param string               $quoteId The quote's uuid.
	 * @param array<string, mixed> $quote   The quote's data.
	 *
	 * @return string|null The contract's id, or null when it was not made.
	 */
	private function makeContract(string $quoteId, array $quote): ?string {
		try {
			return $this->contracts->make(quoteId: $quoteId, quote: $quote);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Pipelinq: could not make the contract of an accepted quote',
				['exception' => $e->getMessage(), 'quote' => $quoteId]
			);
			return null;
		}
	}//end makeContract()

	/**
	 * Put the new contract in the scope of its quote's SLA policy, or log why not.
	 *
	 * @param array<string, mixed> $quote      The quote's data.
	 * @param string               $contractId The contract's id.
	 *
	 * @return void
	 */
	private function scopeSla(array $quote, string $contractId): void {
		try {
			$this->slaScope->activate(quote: $quote, contractId: $contractId);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Pipelinq: the contract was made but its SLA policy was not scoped to it',
				['exception' => $e->getMessage(), 'contract' => $contractId]
			);
		}
	}//end scopeSla()

	/**
	 * The quote this event moved into `accepted` and that has no contract yet, or null.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return ObjectEntityInterface|null The quote's entity.
	 */
	private function newlyAcceptedQuote(Event $event): ?ObjectEntityInterface {
		if (($event instanceof ObjectUpdatedEvent) === false || $this->isQuote(entity: $event->getNewObject()) === false) {
			return null;
		}

		if ($this->acceptedWithoutContract(event: $event) === false) {
			return null;
		}

		return $event->getNewObject();
	}//end newlyAcceptedQuote()

	/**
	 * Whether this update moved the quote into `accepted` and it has no contract yet.
	 *
	 * @param ObjectUpdatedEvent $event The update.
	 *
	 * @return bool True when its contract is to be made.
	 */
	private function acceptedWithoutContract(ObjectUpdatedEvent $event): bool {
		$old = (array) ($event->getOldObject()?->getObject() ?? []);
		return ($old['status'] ?? '') !== 'accepted' && $this->contracts->due(quote: (array) $event->getNewObject()->getObject()) === true;
	}//end acceptedWithoutContract()

	/**
	 * Whether the entity is a sales quote.
	 *
	 * @param ObjectEntityInterface $entity The entity.
	 *
	 * @return bool True for a quote.
	 */
	private function isQuote(ObjectEntityInterface $entity): bool {
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'salesQuote_schema', '');
		return $schema !== '' && (string) $entity->getSchema() === $schema;
	}//end isQuote()
}//end class
