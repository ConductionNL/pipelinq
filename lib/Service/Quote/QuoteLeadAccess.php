<?php

/**
 * Pipelinq QuoteLeadAccess.
 *
 * Who may act on a quote: the caller who may act on its lead.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Quote
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Quote;

use OCA\Pipelinq\Kernel\Contracts\CallerObjectReaderInterface;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;

/**
 * The lead check the quote actions share (new version, convert to request):
 * a quote follows its lead's access, and a quote without a lead is open to
 * every user.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management-enterprise
 */
class QuoteLeadAccess {

	/**
	 * Constructor.
	 *
	 * @param CallerObjectReaderInterface $reader       Reads the lead as the caller.
	 * @param ObjectOwnerAccessPolicy     $accessPolicy Who may act on a lead.
	 */
	public function __construct(
		private readonly CallerObjectReaderInterface $reader,
		private readonly ObjectOwnerAccessPolicy $accessPolicy,
	) {
	}//end __construct()

	/**
	 * Whether the caller may act on the quote's lead.
	 *
	 * @param string               $uid   The caller.
	 * @param array<string, mixed> $quote The quote.
	 *
	 * @return bool True when allowed, or when the quote has no lead.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management-enterprise
	 */
	public function mayUseLead(string $uid, array $quote): bool {
		$leadId = self::leadIdOf(quote: $quote);
		if ($leadId === '') {
			return true;
		}

		$lead = $this->reader->read(id: $leadId, schemaKey: 'lead_schema');
		if ($lead === null) {
			return false;
		}

		$lead['id'] = ($lead['id'] ?? $leadId);
		return $this->accessPolicy->mayAccess(uid: $uid, object: $lead, ownerField: 'assignee');
	}//end mayUseLead()

	/**
	 * The quote's lead id: a plain id, or the id (else uuid) of an embedded lead.
	 *
	 * @param array<string, mixed> $quote The quote.
	 *
	 * @return string The lead id, or '' without one.
	 */
	private static function leadIdOf(array $quote): string {
		$leadId = $quote['lead'] ?? '';
		if (is_array($leadId) === true) {
			$leadId = ($leadId['id'] ?? ($leadId['uuid'] ?? ''));
		}

		if (is_string($leadId) === false) {
			return '';
		}

		return $leadId;
	}//end leadIdOf()
}//end class
