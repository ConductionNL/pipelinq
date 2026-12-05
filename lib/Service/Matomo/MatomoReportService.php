<?php

/**
 * Pipelinq MatomoReportService.
 *
 * Reads three Matomo reports for a window: campaigns, referrer types and
 * goals. It is the second analytics source of phase 5, and the first-party one:
 * a public-sector tenant that cannot put a third-party tracker on its site can
 * run Matomo itself and still see what happened after the click.
 *
 * NO TOKEN REACHES THIS CLASS. Rule 2 of the marketing architecture and
 * ADR-064 put every secret in the OpenRegister credential broker. What
 * Pipelinq holds is `matomo.credential_ref`, a credential UUID, and all it
 * ever reads from it is the STATUS, through {@see BrokerCredentialReader},
 * whose readable allow-list has no token field in it. The call itself leaves
 * through the OpenConnector source named by `matomo.source_id`, which is where
 * the credential is resolved and injected.
 *
 * The service refuses to call when that credential is not active. A dead grant
 * that is allowed to reach Matomo comes back as a 401 buried in a call log,
 * which reads as "Matomo is broken" rather than as "reconnect the account".
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Matomo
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
 * @spec openspec/specs/marketing-analytics-connectors/spec.md#requirement-matomo-is-read-through-a-source-with-the-token-as-a-credential-reference
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Matomo;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\MatomoReportServiceInterface;
use OCA\Pipelinq\Service\CampaignService;
use OCA\Pipelinq\Service\Egress\ConnectorEgress;
use OCA\Pipelinq\Service\Egress\EgressResult;
use OCA\Pipelinq\Service\Social\BrokerCredentialReader;
use OCP\IAppConfig;
use Override;

/**
 * Campaign, referrer and goal reports out of Matomo.
 *
 * @spec openspec/specs/marketing-analytics-connectors/spec.md#requirement-matomo-is-read-through-a-source-with-the-token-as-a-credential-reference
 */
class MatomoReportService implements MatomoReportServiceInterface {

	/**
	 * App-config key naming the OpenConnector source that reaches Matomo.
	 *
	 * @var string
	 */
	public const SOURCE_KEY = 'matomo.source_id';

	/**
	 * App-config key holding the brokered credential's UUID. Never a token.
	 *
	 * @var string
	 */
	public const CREDENTIAL_KEY = 'matomo.credential_ref';

	/**
	 * App-config key holding the Matomo site id.
	 *
	 * @var string
	 */
	public const SITE_KEY = 'matomo.site_id';

	/**
	 * The Matomo entry point, relative to the source's own location.
	 *
	 * @var string
	 */
	public const ENDPOINT = '/index.php';

	/**
	 * The three reports, by the name the response uses.
	 *
	 * Each is a READ. `Referrers.getCampaigns` is core Matomo rather than the
	 * MarketingCampaignsReporting plugin's own method, so a plain Matomo
	 * answers it. Matomo recognises `mtm_*` and `utm_*` alike, so the labels
	 * that come back are the campaign values Pipelinq already mints.
	 *
	 * @var array<string, string>
	 */
	public const REPORTS = [
		'campaigns' => 'Referrers.getCampaigns',
		'referrerTypes' => 'Referrers.getReferrerType',
		'goals' => 'Goals.get',
	];

	/**
	 * The Matomo method that counts a window's site visits.
	 *
	 * @var string
	 */
	public const VISITS_METHOD = 'VisitsSummary.get';

	/**
	 * Constructor.
	 *
	 * @param ConnectorEgress $egress The single outbound seam.
	 * @param BrokerCredentialReader $credentials Reads a credential's status, never its secret.
	 * @param CampaignService $campaigns Our own campaigns, to match rows onto.
	 * @param IAppConfig $appConfig Pipelinq app config.
	 *
	 * @spec openspec/specs/marketing-analytics-connectors/spec.md#requirement-matomo-is-read-through-a-source-with-the-token-as-a-credential-reference
	 */
	public function __construct(
		private ConnectorEgress $egress,
		private BrokerCredentialReader $credentials,
		private CampaignService $campaigns,
		private IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The three reports for a window, or the reason there are none.
	 *
	 * @param string $from Window start `YYYY-MM-DD`.
	 * @param string $to Window end `YYYY-MM-DD`, inclusive.
	 *
	 * @return array<string, mixed> `{connected, reason, from, to, campaigns[], referrerTypes[], goals}`.
	 *
	 * @spec openspec/specs/marketing-analytics-connectors/spec.md#requirement-three-matomo-reports-matched-to-the-campaigns-we-already-mint
	 */
	public function report(string $from, string $to): array {
		return $this->read(from: $from, to: $to)['report'];
	}//end report()

	/**
	 * The page's reports for a window, and how the read went.
	 *
	 * A failed call leaves its own report empty and the page's answer as it
	 * was. The outcome says how the read went for the `matomo` connection row:
	 * the refusal when the read could not start, the first failed or refused
	 * call otherwise, or `connected` when Matomo answered every call.
	 *
	 * @param string $from Window start `YYYY-MM-DD`.
	 * @param string $to Window end `YYYY-MM-DD`, inclusive.
	 *
	 * @return array{report: array<string, mixed>, outcome: array<string, mixed>}
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/prometheus-metrics/spec.md#requirement-one-check-reports-the-state-of-every-configured-connection
	 */
	public function read(string $from, string $to): array {
		$refusal = $this->refusal();
		if ($refusal !== null) {
			$report = ($refusal + ['from' => $from, 'to' => $to, 'campaigns' => [], 'referrerTypes' => [], 'goals' => []]);
			return ['report' => $report, 'outcome' => $refusal];
		}

		$out     = ['connected' => true, 'reason' => '', 'from' => $from, 'to' => $to];
		$failure = null;
		foreach (self::REPORTS as $name => $method) {
			$result     = $this->fetch(method: $method, range: ($from . ',' . $to));
			$failure    = ($failure ?? self::readFailure(result: $result));
			$out[$name] = ($result->json() ?? []);
		}

		$out['campaigns'] = $this->matchCampaigns(rows: (array)$out['campaigns']);

		return ['report' => $out, 'outcome' => ($failure ?? ['connected' => true, 'failure' => '', 'reason' => ''])];
	}//end read()

	/**
	 * The site visits Matomo counts for a window, or the reason there are none.
	 *
	 * @param string $from Window start `YYYY-MM-DD`.
	 * @param string $to Window end `YYYY-MM-DD`, inclusive.
	 *
	 * @return array<string, mixed> `{connected, reason, from, to, visits}`; `visits` is null when unread.
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/marketing-analytics-connectors/spec.md#requirement-website-traffic-shows-next-to-the-pipeline-for-the-same-period
	 */
	#[Override]
	public function visits(string $from, string $to): array {
		return $this->readVisits(from: $from, to: $to)['report'];
	}//end visits()

	/**
	 * The site visits for a window, and how the read went.
	 *
	 * One `VisitsSummary.get` call over the window as a range. Matomo answers
	 * a range without traffic with an empty body, which counts as 0 visits.
	 *
	 * @param string $from Window start `YYYY-MM-DD`.
	 * @param string $to Window end `YYYY-MM-DD`, inclusive.
	 *
	 * @return array{report: array<string, mixed>, outcome: array<string, mixed>}
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/marketing-analytics-connectors/spec.md#requirement-website-traffic-shows-next-to-the-pipeline-for-the-same-period
	 */
	public function readVisits(string $from, string $to): array {
		$failure = $this->refusal();
		$result  = null;
		if ($failure === null) {
			$result  = $this->fetch(method: self::VISITS_METHOD, range: ($from . ',' . $to));
			$failure = self::readFailure(result: $result);
		}

		if ($failure !== null) {
			return ['report' => ($failure + ['from' => $from, 'to' => $to, 'visits' => null]), 'outcome' => $failure];
		}

		$summary = ($result?->json() ?? []);
		$report  = [
			'connected' => true,
			'reason' => '',
			'from' => $from,
			'to' => $to,
			'visits' => (int)($summary['nb_visits'] ?? 0),
		];

		return ['report' => $report, 'outcome' => ['connected' => true, 'failure' => '', 'reason' => '']];
	}//end readVisits()

	/**
	 * Why one call of a read failed, or null when Matomo answered it.
	 *
	 * A call can fail at the source (the egress result carries why), or
	 * Matomo can answer it with its own error body, which is how it refuses a
	 * token: `{"result": "error", "message": "..."}`. An answer that is not
	 * JSON counts as failed too, because no report can be read from it.
	 *
	 * @param EgressResult $result The call's result.
	 *
	 * @return array{connected: false, failure: string, reason: string}|null
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/prometheus-metrics/spec.md#requirement-one-check-reports-the-state-of-every-configured-connection
	 */
	public static function readFailure(EgressResult $result): ?array {
		if ($result->succeeded === false) {
			$reason = trim($result->reason);
			if ($reason === '') {
				$reason = 'The Matomo source did not answer.';
			}

			return ['connected' => false, 'failure' => ($result->failure ?? EgressResult::UNAVAILABLE), 'reason' => $reason];
		}

		$decoded = $result->json();
		if ($decoded === null) {
			return ['connected' => false, 'failure' => EgressResult::UNPARSABLE, 'reason' => 'Matomo answered with something that is not JSON.'];
		}

		if (($decoded['result'] ?? null) === 'error') {
			$message = trim((string)($decoded['message'] ?? ''));
			return ['connected' => false, 'failure' => EgressResult::REFUSED, 'reason' => trim('Matomo refused the read. ' . $message)];
		}

		return null;
	}//end readFailure()

	/**
	 * Why this read cannot happen, or null when it can.
	 *
	 * @return array{connected: bool, reason: string, failure: string}|null
	 *
	 * @spec openspec/specs/marketing-analytics-connectors/spec.md#requirement-matomo-is-read-through-a-source-with-the-token-as-a-credential-reference
	 */
	public function refusal(): ?array {
		if ($this->egress->isConfigured(configKey: self::SOURCE_KEY) === false) {
			return $this->notConfigured(reason: 'No Matomo source is configured under ' . self::SOURCE_KEY . '.');
		}

		$credentialRef = $this->credentialRef();
		if ($credentialRef === '') {
			return $this->notConfigured(reason: 'No credential is referenced under ' . self::CREDENTIAL_KEY . '.');
		}

		return $this->credentialRefusal(status: $this->credentials->status(credentialRef: $credentialRef));
	}//end refusal()

	/**
	 * A not-configured refusal with its reason.
	 *
	 * @param string $reason Why.
	 *
	 * @return array{connected: false, failure: string, reason: string}
	 */
	private function notConfigured(string $reason): array {
		return ['connected' => false, 'failure' => EgressResult::NOT_CONFIGURED, 'reason' => $reason];
	}//end notConfigured()

	/**
	 * The refusal the broker's credential status calls for: not configured
	 * when it could not be read, relink needed when it is not active, none
	 * when it is.
	 *
	 * @param string $status The broker's status, '' when unreadable.
	 *
	 * @return array{connected: false, failure: string, reason: string}|null
	 */
	private function credentialRefusal(string $status): ?array {
		if ($status === '') {
			return $this->notConfigured(reason: 'The referenced credential could not be read from the broker.');
		}

		if ($status !== 'active') {
			return [
				'connected' => false,
				'failure' => 'relink_needed',
				'reason' => 'The Matomo credential is ' . $status . '. Reconnect it in the credential broker.',
			];
		}

		return null;
	}//end credentialRefusal()

	/**
	 * The configured credential reference.
	 *
	 * @return string The UUID, or an empty string.
	 *
	 * @spec openspec/specs/marketing-analytics-connectors/spec.md#requirement-matomo-is-read-through-a-source-with-the-token-as-a-credential-reference
	 */
	public function credentialRef(): string {
		return trim($this->appConfig->getValueString(AppIdentity::APP_ID, self::CREDENTIAL_KEY, ''));
	}//end credentialRef()

	/**
	 * Whether a value written into the credential reference field is in fact
	 * a Matomo token. Matomo's `token_auth` is 32 hexadecimal characters, and
	 * pasting one here is the single most likely way rule 2 gets broken.
	 *
	 * @param string $value The value being written.
	 *
	 * @return bool True when it looks like a token rather than a reference.
	 *
	 * @spec openspec/specs/marketing-analytics-connectors/spec.md#requirement-matomo-is-read-through-a-source-with-the-token-as-a-credential-reference
	 */
	public static function looksLikeAToken(string $value): bool {
		return (preg_match('/^[0-9a-fA-F]{32}$/', trim($value)) === 1);
	}//end looksLikeAToken()

	/**
	 * One report call.
	 *
	 * @param string $method The Matomo API method.
	 * @param string $range  The window as `start,end`.
	 *
	 * @return EgressResult The call's result.
	 */
	private function fetch(string $method, string $range): EgressResult {
		return $this->egress->read(
			configKey: self::SOURCE_KEY,
			endpoint: self::ENDPOINT,
			config: [
				'query' => [
					'module' => 'API',
					'method' => $method,
					'idSite' => $this->siteId(),
					'period' => 'range',
					'date' => $range,
					'format' => 'JSON',
					'filter_limit' => '100',
				],
			],
		);
	}//end fetch()

	/**
	 * Match Matomo's campaign rows onto the campaigns Pipelinq mints.
	 *
	 * @param array<int|string, mixed> $rows The rows Matomo returned.
	 *
	 * @return array<int, array<string, mixed>> The rows, each marked matched or not.
	 *
	 * @spec openspec/specs/marketing-analytics-connectors/spec.md#requirement-three-matomo-reports-matched-to-the-campaigns-we-already-mint
	 */
	private function matchCampaigns(array $rows): array {
		$ours = $this->campaignsByUtm();
		$out = [];
		foreach ($rows as $row) {
			if (is_array($row) === true) {
				$out[] = $this->campaignRow(row: $row, ours: $ours);
			}
		}

		return $out;
	}//end matchCampaigns()

	/**
	 * Our campaigns keyed on their trimmed, lower-cased utm value; a later
	 * campaign on the same value wins, one without a value is left out.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function campaignsByUtm(): array {
		$ours = [];
		foreach ($this->campaigns->all() as $campaign) {
			$value = mb_strtolower(trim((string)($campaign['utmCampaign'] ?? '')), 'UTF-8');
			if ($value !== '') {
				$ours[$value] = $campaign;
			}
		}

		return $ours;
	}//end campaignsByUtm()

	/**
	 * One Matomo row with the campaign of ours it names, if any.
	 *
	 * @param array<string, mixed>                $row  The Matomo row.
	 * @param array<string, array<string, mixed>> $ours Our campaigns by utm value.
	 *
	 * @return array{campaign: string, visits: int, actions: int, matched: bool, campaignId: string, campaignName: string}
	 */
	private function campaignRow(array $row, array $ours): array {
		$label = trim((string)($row['label'] ?? ''));
		$match = ($ours[mb_strtolower($label, 'UTF-8')] ?? null);
		return [
			'campaign' => $label,
			'visits' => (int)($row['nb_visits'] ?? 0),
			'actions' => (int)($row['nb_actions'] ?? 0),
			'matched' => ($match !== null),
			'campaignId' => (string)($match['id'] ?? ($match['@self']['id'] ?? '')),
			'campaignName' => (string)($match['name'] ?? ''),
		];
	}//end campaignRow()

	/**
	 * The configured Matomo site id, defaulting to the first site.
	 *
	 * @return string
	 */
	private function siteId(): string {
		$value = trim($this->appConfig->getValueString(AppIdentity::APP_ID, self::SITE_KEY, ''));
		if ($value === '') {
			return '1';
		}

		return $value;
	}//end siteId()
}//end class
