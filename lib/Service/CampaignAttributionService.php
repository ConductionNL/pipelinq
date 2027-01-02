<?php

/**
 * Pipelinq CampaignAttributionService.
 *
 * Divides a campaign's value over the touchpoints that earned it, in
 * three models, and decides what a lead is worth in the first place.
 *
 * 🔴 NOTHING HERE IS STORED. The models are computed from the touchpoint
 * log every time the report is read. A stored answer is a second truth:
 * it disagrees with the log the moment a touchpoint arrives late, and
 * nobody can tell which of the two is wrong. The `attributionLink`
 * schema carries `model` and `touchpointIds` so a written row can say
 * what produced it; this service never reads its own output.
 *
 * Closing has two rules and the report says which one it used. A lead
 * whose client maps to a shillinq customer with paid AR invoices in the
 * window closes on that money. Any other won lead closes on its own
 * value, which is a forecast and is reported as one. An invoice is
 * claimed by at most one lead per report: two leads for the same client
 * would otherwise each count it and the campaign would report double
 * what shillinq booked.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-attribution-is-computed-at-report-time-in-three-models
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\Kernel\Contracts\TouchpointServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ConfiguredListObjectStoreInterface;

/**
 * CampaignAttributionService: first touch, last touch, linear, and the close.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The total is the sum of small private steps; each method stays under the method thresholds.
 *
 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-attribution-is-computed-at-report-time-in-three-models
 */
class CampaignAttributionService {

	/**
	 * The models this service computes. All three, every time: computing
	 * one is no cheaper than computing three over the same log, and a
	 * reader who has to reload the page to compare them will not.
	 *
	 * @var array<int, string>
	 */
	public const MODELS = ['first', 'last', 'linear'];

	/**
	 * The lead schema slug.
	 *
	 * @var string
	 */
	public const LEAD_SCHEMA_SLUG = 'lead';

	/**
	 * The client schema slug.
	 *
	 * @var string
	 */
	public const CLIENT_SCHEMA_SLUG = 'client';

	/**
	 * The client property carrying the shillinq customer reference. The
	 * seam `time-billing-handoff-emit` already established, reused rather
	 * than a second mapping nobody would maintain.
	 *
	 * @var string
	 */
	public const CLIENT_SHILLINQ_REF = 'shillinqOrganisationRef';

	/**
	 * Closing basis: money shillinq recorded as collected.
	 *
	 * @var string
	 */
	public const BASIS_PAID_INVOICE = 'paid_invoice';

	/**
	 * Closing basis: a lead somebody marked won.
	 *
	 * @var string
	 */
	public const BASIS_WON_LEAD = 'won_lead';

	/**
	 * Closing basis: the lead has not closed at all.
	 *
	 * @var string
	 */
	public const BASIS_OPEN = 'open';

	/**
	 * Constructor.
	 *
	 * @param ConfiguredListObjectStoreInterface $store Register-scoped object access.
	 * @param TouchpointServiceInterface $touchpoints The touchpoint log.
	 * @param ShillinqInvoiceReader $invoices Paid AR invoices, read only.
	 *
	 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-attribution-is-computed-at-report-time-in-three-models
	 */
	public function __construct(
		private ConfiguredListObjectStoreInterface $store,
		private TouchpointServiceInterface $touchpoints,
		private ShillinqInvoiceReader $invoices,
	) {
	}//end __construct()

	/**
	 * Attribution for one campaign over a window.
	 *
	 * @param string $campaignId The campaign.
	 * @param string $from Window start `YYYY-MM-DD`, may be empty.
	 * @param string $to Window end `YYYY-MM-DD`, may be empty.
	 *
	 * @return array<string, mixed> `touchpoints[]`, `leads[]`, `totals` and
	 *         `models`: the whole attribution record.
	 *
	 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-attribution-is-computed-at-report-time-in-three-models
	 */
	public function forCampaign(string $campaignId, string $from = '', string $to = ''): array {
		$touchpoints = $this->touchpoints->forCampaign(campaignId: $campaignId);
		$leads = $this->leadsFor(campaignId: $campaignId, touchpoints: $touchpoints);

		return $this->attribution(touchpoints: $touchpoints, closes: $this->closeAll(leads: $leads, window: [$from, $to]));
	}//end forCampaign()

	/**
	 * The attribution record of a campaign's touchpoints and its leads' closes.
	 *
	 * @param array<int, array<string, mixed>>    $touchpoints The campaign's touchpoints.
	 * @param array<string, array<string, mixed>> $closes      Lead id to closed record.
	 *
	 * @return array<string, mixed> `touchpoints[]`, `leads[]`, `totals` and `models`.
	 */
	private function attribution(array $touchpoints, array $closes): array {
		return [
			'touchpoints' => $touchpoints,
			'leads' => array_values($closes),
			'totals' => $this->totals(closes: $closes),
			'models' => $this->models(touchpoints: $touchpoints, closes: $closes),
		];
	}//end attribution()

	/**
	 * Split one lead's value over its touchpoints, in one model.
	 *
	 * First touch gives the whole value to the earliest touchpoint, last
	 * touch to the latest, and linear splits it evenly. A lead with one
	 * touchpoint therefore reports the same value under all three, which
	 * is the property that says the models agree where they should.
	 *
	 * @param array<int, array<string, mixed>> $touchpoints The lead's touchpoints, oldest first.
	 * @param float $value The lead's closed value.
	 * @param string $model One of `first`, `last`, `linear`.
	 *
	 * @return array<string, float> Touchpoint id to attributed value.
	 *
	 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-attribution-is-computed-at-report-time-in-three-models
	 */
	public function split(array $touchpoints, float $value, string $model): array {
		$ids = $this->distinctIds(touchpoints: $touchpoints);

		if ($ids === [] || $value === 0.0) {
			return [];
		}

		return self::modelSplit(ids: $ids, rule: ['model' => $model, 'value' => $value]);
	}//end split()

	/**
	 * Split a value over the distinct touchpoint ids by one model.
	 *
	 * @param list<string>                      $ids  The distinct touchpoint ids, oldest first; not empty.
	 * @param array{model: string, value: float} $rule The model and the lead's closed value.
	 *
	 * @return array<string, float> Touchpoint id to attributed value.
	 */
	private static function modelSplit(array $ids, array $rule): array {
		$value = $rule['value'];
		if ($rule['model'] === 'first') {
			return [$ids[0] => $value];
		}

		if ($rule['model'] === 'last') {
			return [$ids[(count($ids) - 1)] => $value];
		}

		return self::evenSplit(ids: $ids, value: $value);
	}//end modelSplit()

	/**
	 * The distinct, non-empty touchpoint ids, in order.
	 *
	 * @param array<int, array<string, mixed>> $touchpoints The lead's touchpoints, oldest first.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-attribution-is-computed-at-report-time-in-three-models
	 */
	private function distinctIds(array $touchpoints): array {
		$ids = [];
		foreach ($touchpoints as $touchpoint) {
			$id = $this->touchpoints->idOf(touchpoint: $touchpoint);
			if ($id !== '' && in_array($id, $ids, true) === false) {
				$ids[] = $id;
			}
		}

		return $ids;
	}//end distinctIds()

	/**
	 * Attribute the value evenly over all touchpoints.
	 *
	 * @param list<string> $ids   The distinct touchpoint ids, oldest first; not empty.
	 * @param float        $value The lead's closed value.
	 *
	 * @return array<string, float> Touchpoint id to attributed value.
	 *
	 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-attribution-is-computed-at-report-time-in-three-models
	 */
	private static function evenSplit(array $ids, float $value): array {
		$share = ($value / (float)count($ids));
		$split = [];
		foreach ($ids as $id) {
			$split[$id] = $share;
		}

		return $split;
	}//end evenSplit()

	/**
	 * What one lead closed on, and for how much.
	 *
	 * @param array<string, mixed> $lead The lead row.
	 * @param string $from Window start.
	 * @param string $to Window end.
	 * @param array<string, string> $claimed Invoice id to the lead that already counted it.
	 *
	 * @return array{basis: string, value: float, currency: string, invoiceIds: array<int, string>}
	 *         The close.
	 *
	 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-attribution-closes-on-a-paid-invoice-or-on-a-won-lead-and-the-report-says-which
	 */
	public function closeFor(array $lead, string $from, string $to, array $claimed = []): array {
		$close = $this->paidInvoiceClose(lead: $lead, query: ['from' => $from, 'to' => $to, 'claimed' => $claimed]);

		return ($close ?? $this->leadClose(lead: $lead));
	}//end closeFor()

	/**
	 * The close on an unclaimed paid invoice of the lead's customer in the window, or null.
	 *
	 * @param array<string, mixed>                                            $lead  The lead row.
	 * @param array{from: string, to: string, claimed: array<string, string>} $query The window, and invoice id to the lead
	 *                                                                              that already counted it.
	 *
	 * @return array{basis: string, value: float, currency: string, invoiceIds: array<int, string>}|null
	 */
	private function paidInvoiceClose(array $lead, array $query): ?array {
		$customerRef = $this->customerRefFor(lead: $lead);
		if ($customerRef === '') {
			return null;
		}

		$invoices = $this->invoices->paidInvoicesFor(customerRef: $customerRef, from: $query['from'], to: $query['to']);

		return self::invoiceClose(invoices: $invoices, claimed: $query['claimed']);
	}//end paidInvoiceClose()

	/**
	 * The close of a lead without an unclaimed paid invoice: its value when won, else open.
	 *
	 * @param array<string, mixed> $lead The lead row.
	 *
	 * @return array{basis: string, value: float, currency: string, invoiceIds: array<int, string>}
	 */
	private function leadClose(array $lead): array {
		if ($this->isWon(lead: $lead) === true) {
			return [
				'basis' => self::BASIS_WON_LEAD,
				'value' => (float)($lead['value'] ?? 0),
				'currency' => 'EUR',
				'invoiceIds' => [],
			];
		}

		return ['basis' => self::BASIS_OPEN, 'value' => 0.0, 'currency' => 'EUR', 'invoiceIds' => []];
	}//end leadClose()

	/**
	 * The paid-invoice close over the invoices no other lead counted yet, or null when none is left.
	 *
	 * @param array<int, array<string, mixed>> $invoices The client's paid invoices in the window.
	 * @param array<string, string>            $claimed  Invoice id to the lead that already counted it.
	 *
	 * @return array{basis: string, value: float, currency: string, invoiceIds: array<int, string>}|null
	 */
	private static function invoiceClose(array $invoices, array $claimed): ?array {
		$total = 0.0;
		$ids = [];
		foreach ($invoices as $invoice) {
			if (isset($claimed[$invoice['id']]) === true) {
				continue;
			}

			$total += $invoice['amount'];
			$ids[] = $invoice['id'];
		}

		if ($ids === []) {
			return null;
		}

		return [
			'basis' => self::BASIS_PAID_INVOICE,
			'value' => $total,
			'currency' => 'EUR',
			'invoiceIds' => $ids,
		];
	}//end invoiceClose()

	/**
	 * Whether a lead counts as won.
	 *
	 * Both spellings are accepted because the app carries both: the
	 * schema's own `status` enum says `won`, while `AttributionService`
	 * and the pipeline board speak of a `closed-won` stage.
	 *
	 * @param array<string, mixed> $lead The lead row.
	 *
	 * @return bool True when the lead is won.
	 *
	 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-attribution-closes-on-a-paid-invoice-or-on-a-won-lead-and-the-report-says-which
	 */
	public function isWon(array $lead): bool {
		if (strtolower(trim((string)($lead['status'] ?? ''))) === 'won') {
			return true;
		}

		$stage = strtolower(trim((string)($lead['stage'] ?? '')));

		return ($stage === 'won' || $stage === 'closed-won' || $stage === 'closed won');
	}//end isWon()

	/**
	 * Every lead of a campaign: those naming it, plus those a touchpoint
	 * names. Both, because a lead created before the campaign existed can
	 * still be reached by a touchpoint, and a lead with no touchpoint yet
	 * still belongs in the count.
	 *
	 * @param string $campaignId The campaign.
	 * @param array<int, array<string, mixed>> $touchpoints The campaign's touchpoints.
	 *
	 * @return array<string, array<string, mixed>> Lead id to lead row.
	 */
	private function leadsFor(string $campaignId, array $touchpoints): array {
		$leads = $this->campaignLeads(campaignId: $campaignId);
		foreach ($touchpoints as $touchpoint) {
			$leadId = trim((string)($touchpoint['leadId'] ?? ''));
			if ($leadId === '' || isset($leads[$leadId]) === true) {
				continue;
			}

			$lead = $this->store->find(schemaSlug: self::LEAD_SCHEMA_SLUG, id: $leadId);
			if ($lead !== null) {
				$leads[$leadId] = $lead;
			}
		}

		return $leads;
	}//end leadsFor()

	/**
	 * The leads that name the campaign, by id; a lead without an id is left out.
	 *
	 * @param string $campaignId The campaign.
	 *
	 * @return array<string, array<string, mixed>> Lead id to lead row.
	 */
	private function campaignLeads(string $campaignId): array {
		$leads = [];
		foreach ($this->store->findAll(schemaSlug: self::LEAD_SCHEMA_SLUG, filters: ['campaignId' => $campaignId]) as $lead) {
			$id = $this->store->idOf(payload: $lead);
			if ($id !== '') {
				$leads[$id] = $lead;
			}
		}

		return $leads;
	}//end campaignLeads()

	/**
	 * Close every lead, claiming each invoice once.
	 *
	 * @param array<string, array<string, mixed>> $leads  Lead id to lead row.
	 * @param array{0: string, 1: string}         $window The window start and end.
	 *
	 * @return array<string, array<string, mixed>> Lead id to the closed record.
	 */
	private function closeAll(array $leads, array $window): array {
		$claimed = [];
		$closes = [];
		foreach ($leads as $leadId => $lead) {
			$close = $this->closeFor(lead: $lead, from: $window[0], to: $window[1], claimed: $claimed);
			foreach ($close['invoiceIds'] as $invoiceId) {
				$claimed[$invoiceId] = $leadId;
			}

			$closes[$leadId] = ['leadId' => $leadId] + self::closedRecord(lead: $lead, close: $close);
		}

		return $closes;
	}//end closeAll()

	/**
	 * A lead's closed record after its id: title, contact, client and the close.
	 *
	 * @param array<string, mixed> $lead  The lead row.
	 * @param array<string, mixed> $close The lead's close.
	 *
	 * @return array<string, mixed>
	 */
	private static function closedRecord(array $lead, array $close): array {
		return [
			'title' => (string)($lead['title'] ?? ''),
			'contactId' => (string)($lead['contact'] ?? ''),
			'clientId' => (string)($lead['client'] ?? ''),
			'basis' => $close['basis'],
			'value' => $close['value'],
			'currency' => $close['currency'],
			'invoiceIds' => $close['invoiceIds'],
		];
	}//end closedRecord()

	/**
	 * The totals per closing basis.
	 *
	 * Reported separately, never as one number, so a reader can see how
	 * much of the attributed value is money shillinq collected and how
	 * much is a forecast somebody entered.
	 *
	 * @param array<string, array<string, mixed>> $closes Lead id to closed record.
	 *
	 * @return array<string, mixed> The totals.
	 */
	private function totals(array $closes): array {
		$totals = [
			self::BASIS_PAID_INVOICE => ['leads' => 0, 'value' => 0.0],
			self::BASIS_WON_LEAD => ['leads' => 0, 'value' => 0.0],
			self::BASIS_OPEN => ['leads' => 0, 'value' => 0.0],
		];

		foreach ($closes as $close) {
			$basis = (string)$close['basis'];
			$totals[$basis]['leads']++;
			$totals[$basis]['value'] += (float)$close['value'];
		}

		return [
			'byBasis' => $totals,
			'leads' => count($closes),
			'attributedValue' => ($totals[self::BASIS_PAID_INVOICE]['value'] + $totals[self::BASIS_WON_LEAD]['value']),
			'currency' => 'EUR',
		];
	}//end totals()

	/**
	 * The three models over the whole campaign.
	 *
	 * @param array<int, array<string, mixed>> $touchpoints The campaign's touchpoints, oldest first.
	 * @param array<string, array<string, mixed>> $closes Lead id to closed record.
	 *
	 * @return array<string, mixed> Model to `byTouchpoint`, `byChannel` and `total`.
	 */
	private function models(array $touchpoints, array $closes): array {
		$perLead = [];
		foreach ($touchpoints as $touchpoint) {
			$leadId = trim((string)($touchpoint['leadId'] ?? ''));
			if ($leadId === '') {
				continue;
			}

			$perLead[$leadId][] = $touchpoint;
		}

		$channels = [];
		foreach ($touchpoints as $touchpoint) {
			$id = $this->touchpoints->idOf(touchpoint: $touchpoint);
			if ($id !== '') {
				$channels[$id] = (string)($touchpoint['channel'] ?? 'direct');
			}
		}

		$models = [];
		$data = ['perLead' => $perLead, 'closes' => $closes, 'channels' => $channels];
		foreach (self::MODELS as $model) {
			$models[$model] = $this->oneModel(data: $data, model: $model);
		}

		return $models;
	}//end models()

	/**
	 * One model over every lead.
	 *
	 * @param array<string, array<string, mixed>> $data  `perLead` (lead id to its touchpoints), `closes` (lead id to
	 *                                                   closed record) and `channels` (touchpoint id to channel).
	 * @param string                              $model The model.
	 *
	 * @return array{byTouchpoint: array<string, float>, byChannel: array<string, float>, total: float}
	 *         The model's answer.
	 */
	private function oneModel(array $data, string $model): array {
		['perLead' => $perLead, 'closes' => $closes, 'channels' => $channels] = $data;
		$byTouchpoint = [];
		$byChannel = [];
		$total = 0.0;

		foreach ($perLead as $leadId => $leadTouchpoints) {
			$value = (float)($closes[$leadId]['value'] ?? 0);
			foreach ($this->split(touchpoints: $leadTouchpoints, value: $value, model: $model) as $id => $share) {
				$byTouchpoint[$id] = (($byTouchpoint[$id] ?? 0.0) + $share);
				$channel = ($channels[$id] ?? 'direct');
				$byChannel[$channel] = (($byChannel[$channel] ?? 0.0) + $share);
				$total += $share;
			}
		}

		return ['byTouchpoint' => $byTouchpoint, 'byChannel' => $byChannel, 'total' => $total];
	}//end oneModel()

	/**
	 * The shillinq customer reference a lead's client carries.
	 *
	 * @param array<string, mixed> $lead The lead row.
	 *
	 * @return string The reference, or an empty string.
	 */
	private function customerRefFor(array $lead): string {
		$clientId = trim((string)($lead['client'] ?? ''));
		if ($clientId === '' || $this->invoices->isAvailable() === false) {
			return '';
		}

		$client = $this->store->find(schemaSlug: self::CLIENT_SCHEMA_SLUG, id: $clientId);
		if ($client === null) {
			return '';
		}

		return trim((string)($client[self::CLIENT_SHILLINQ_REF] ?? ''));
	}//end customerRefFor()
}//end class
