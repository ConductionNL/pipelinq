<?php

/**
 * Pipelinq ConnectionReportService.
 *
 * Tells integriq's connection registry what a pipelinq check observed about
 * one of the connections `lib/Settings/connections.json` declares. Integriq
 * owns the rows the Integrations page lists and works out each status itself
 * (hydra change connection-registry, design D4). Pipelinq only reports what
 * it alone can see: whether a CTI adapter loads, how ready each social
 * network is in OpenRegister's credential broker, and whether Matomo answered
 * its last read.
 *
 * The hand-off is a same-instance typed event (ADR-041). The event class is a
 * string constant behind `class_exists()`, because a `use` of an Integriq
 * class would fatal at autoload on an instance without Integriq.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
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
 * @spec openspec/changes/archive/2026-11-28-adopt-connection-registry/specs/admin-settings/spec.md#requirement-req-as-132-pipelinq-reports-what-its-own-checks-observe
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\ConnectionReportServiceInterface;
use OCA\Pipelinq\Service\Egress\EgressResult;
use OCA\Pipelinq\Service\Social\SocialBrokerGateway;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Sends connection status reports to integriq.
 *
 * @spec openspec/changes/archive/2026-11-28-adopt-connection-registry/specs/admin-settings/spec.md#requirement-req-as-132-pipelinq-reports-what-its-own-checks-observe
 */
class ConnectionReportService implements ConnectionReportServiceInterface {

	/**
	 * Integriq's report event (ADR-041). Named by string so pipelinq stays
	 * installable without integriq: the class only exists when integriq does.
	 *
	 * @var string
	 */
	public const STATUS_EVENT = 'OCA\Integriq\Event\ConnectionStatusReportedEvent';

	/**
	 * The connection keys `lib/Settings/connections.json` declares, in order.
	 * A key outside this set is a caller's typo, not a new connection: adding
	 * one means declaring it in that file too. A unit test keeps the two equal.
	 *
	 * @var array<int, string>
	 */
	public const KEYS = [
		'cti',
		'social-mastodon',
		'social-bluesky',
		'social-linkedin',
		'social-x',
		'social-facebook',
		'social-instagram',
		'social-threads',
		'berichtenbox',
		'mail-provider',
		'matomo',
	];

	/**
	 * The six states the registry accepts (hydra design D3). Anything else is
	 * refused here, so a typo never travels to integriq only to be dropped.
	 *
	 * @var array<int, string>
	 */
	public const STATUSES = [
		'configured',
		'limited',
		'unconfigured',
		'simulated',
		'unavailable',
		'error',
	];

	/**
	 * The broker's readiness state mapped onto a registry status.
	 *
	 * `preview` reads `limited`: an account connects and each post is
	 * attempted, and the network may still refuse it. The contract names that
	 * state since hydra#673 (design D4), where `unavailable` would say the
	 * network does not work at all.
	 *
	 * @var array<string, string>
	 */
	public const READINESS_STATUS = [
		SocialBrokerGateway::READY => 'configured',
		SocialBrokerGateway::PREVIEW => 'limited',
		SocialBrokerGateway::NOT_CONFIGURED => 'unconfigured',
	];

	/**
	 * What a `limited` social row says: the part that works, then the part
	 * that does not. The broker's own reason only covers the second half.
	 *
	 * @var string
	 */
	public const PREVIEW_MESSAGE = 'You can connect an account, and every post is attempted. '
		. 'The network may still refuse a post: the credential broker supports it as a preview only.';

	/**
	 * What the `matomo` row says when every report of a read was answered.
	 *
	 * @var string
	 */
	public const MATOMO_ANSWERED = 'Matomo answered the campaign, referrer and goal reports.';

	/**
	 * Constructor.
	 *
	 * @param IEventDispatcher $eventDispatcher Sends the integriq event (ADR-041).
	 * @param LoggerInterface $logger Records a report that could not be sent.
	 */
	public function __construct(
		private readonly IEventDispatcher $eventDispatcher,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Report one connection's status to integriq.
	 *
	 * Never throws: this runs beside a check whose own answer is what the
	 * caller returns, and a report that cannot be delivered must not turn that
	 * answer into a 500. Without integriq nothing is sent and nothing is
	 * logged, because a missing optional app is not a fault.
	 *
	 * @param string $key One of {@see self::KEYS}.
	 * @param string $status One of {@see self::STATUSES}.
	 * @param string $message What the check observed.
	 *
	 * @return bool True when the report was dispatched.
	 *
	 * @spec openspec/changes/archive/2026-11-28-adopt-connection-registry/specs/admin-settings/spec.md#requirement-req-as-132-pipelinq-reports-what-its-own-checks-observe
	 */
	public function report(string $key, string $status, string $message = ''): bool {
		if ($this->isUndeclared(key: $key, status: $status) === true) {
			return false;
		}

		return $this->dispatchReport(report: ['key' => $key, 'status' => $status, 'message' => $message]);
	}//end report()

	/**
	 * Dispatch a connection report as integriq's status event; a failure is logged.
	 *
	 * Without the event class integriq ships nothing is sent.
	 *
	 * @param array{key: string, status: string, message: string} $report The connection key, status and message.
	 *
	 * @return bool True when the report was dispatched.
	 */
	private function dispatchReport(array $report): bool {
		$eventClass = $this->resolveEventClass(eventClass: self::STATUS_EVENT);
		if ($eventClass === null) {
			return false;
		}

		try {
			return $this->dispatchEvent(eventClass: $eventClass, report: $report);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Pipelinq: could not send a connection report to integriq',
				['key' => $report['key'], 'exception' => $e->getMessage()]
			);
			return false;
		}//end try
	}//end dispatchReport()

	/**
	 * Build the status event of a report and dispatch it.
	 *
	 * @param class-string         $eventClass The event class integriq defines.
	 * @param array<string, mixed> $report     The report to send.
	 *
	 * @return bool True when the event was dispatched.
	 */
	private function dispatchEvent(string $eventClass, array $report): bool {
		$event = $this->reportEvent(eventClass: $eventClass, report: $report);
		if ($event === null) {
			return false;
		}

		$this->eventDispatcher->dispatchTyped($event);
		return true;
	}//end dispatchEvent()

	/**
	 * The status event of a report, or null when the class is not an event.
	 *
	 * @param class-string         $eventClass The event class integriq defines.
	 * @param array<string, mixed> $report     The report.
	 *
	 * @return Event|null The event.
	 */
	private function reportEvent(string $eventClass, array $report): ?Event {
		$event = new $eventClass(
			app: AppIdentity::APP_ID,
			key: $report['key'],
			status: $report['status'],
			message: $report['message'],
		);
		if ($event instanceof Event === false) {
			return null;
		}

		return $event;
	}//end reportEvent()

	/**
	 * Whether the key or the status is outside the contract; the refusal is logged.
	 *
	 * The key is checked first, so an undeclared key is reported as such whatever its status.
	 *
	 * @param string $key    The connection key.
	 * @param string $status The status.
	 *
	 * @return bool True when the report must not be sent.
	 */
	private function isUndeclared(string $key, string $status): bool {
		if (in_array($key, self::KEYS, true) === false) {
			$this->logger->warning(
				'Pipelinq: refusing to report an undeclared connection key',
				['key' => $key]
			);
			return true;
		}

		if (in_array($status, self::STATUSES, true) === false) {
			$this->logger->warning(
				'Pipelinq: refusing to report an unknown connection status',
				['key' => $key, 'status' => $status]
			);
			return true;
		}

		return false;
	}//end isUndeclared()

	/**
	 * Report the outcome of the CTI Test connection for the `cti` row.
	 *
	 * The check resolves the chosen platform's adapter and makes no call to the
	 * platform, so a passing check says exactly that and no more.
	 *
	 * @param array<string, mixed> $outcome `{ok, platform, message}` from CtiService::testConnection().
	 *
	 * @return bool True when the report was dispatched.
	 *
	 * @spec openspec/changes/archive/2026-11-28-adopt-connection-registry/specs/admin-settings/spec.md#requirement-req-as-132-pipelinq-reports-what-its-own-checks-observe
	 */
	#[Override]
	public function reportCtiCheck(array $outcome): bool {
		$platform = trim((string)($outcome['platform'] ?? ''));

		if (($outcome['ok'] ?? false) === true) {
			return $this->report(
				key: 'cti',
				status: 'configured',
				message: 'The ' . $platform . ' adapter loads. This check makes no call to the platform.'
			);
		}

		if ($platform === '') {
			return $this->report(key: 'cti', status: 'unconfigured', message: 'No telephony platform is chosen.');
		}

		$reason = trim((string)($outcome['message'] ?? ''));
		return $this->report(
			key: 'cti',
			status: 'error',
			message: trim('The ' . $platform . ' adapter does not load. ' . $reason)
		);
	}//end reportCtiCheck()

	/**
	 * Report every social network's broker readiness for its `social-*` row.
	 *
	 * @param array<string, mixed> $readiness Network => `{state, reason}`, from SocialAdapterRegistry::readiness().
	 *
	 * @return array<int, string> The connection keys a report was dispatched for.
	 *
	 * @spec openspec/changes/archive/2026-11-28-adopt-connection-registry/specs/admin-settings/spec.md#requirement-req-as-132-pipelinq-reports-what-its-own-checks-observe
	 */
	#[Override]
	public function reportSocialReadiness(array $readiness): array {
		$sent = [];
		foreach ($readiness as $network => $entry) {
			$key = 'social-' . (string)$network;
			if (is_array($entry) === true && $this->reportedNetwork(key: $key, entry: $entry) === true) {
				$sent[] = $key;
			}
		}

		return $sent;
	}//end reportSocialReadiness()

	/**
	 * Report how the last Matomo read went for the `matomo` row.
	 *
	 * A read Matomo answered reads `configured`. A read that could not start
	 * because a setting is missing reads `unconfigured`. Anything else, such as
	 * a refused token or a credential that needs relinking, reads `error` with
	 * the reason the read gave.
	 *
	 * @param array<string, mixed> $outcome `{connected, failure, reason}` from MatomoReportService.
	 *
	 * @return bool True when the report was dispatched.
	 *
	 * @spec openspec/specs/prometheus-metrics/spec.md#requirement-one-check-reports-the-state-of-every-configured-connection
	 */
	#[Override]
	public function reportMatomoRead(array $outcome): bool {
		if (($outcome['connected'] ?? false) === true) {
			return $this->report(key: 'matomo', status: 'configured', message: self::MATOMO_ANSWERED);
		}

		$reason = trim((string)($outcome['reason'] ?? ''));
		if (($outcome['failure'] ?? '') === EgressResult::NOT_CONFIGURED) {
			return $this->report(key: 'matomo', status: 'unconfigured', message: $reason);
		}

		if ($reason === '') {
			$reason = 'The Matomo read failed.';
		}

		return $this->report(key: 'matomo', status: 'error', message: $reason);
	}//end reportMatomoRead()

	/**
	 * Report one declared network's readiness; an unknown state or undeclared network sends nothing.
	 *
	 * @param string               $key   The `social-*` connection key.
	 * @param array<string, mixed> $entry The network's `{state, reason}`.
	 *
	 * @return bool Whether a report was dispatched.
	 */
	private function reportedNetwork(string $key, array $entry): bool {
		$status = (self::READINESS_STATUS[(string)($entry['state'] ?? '')] ?? null);
		if ($status === null || in_array($key, self::KEYS, true) === false) {
			return false;
		}

		return $this->report(key: $key, status: $status, message: $this->readinessMessage(status: $status, entry: $entry));
	}//end reportedNetwork()

	/**
	 * The message for a network's readiness: the preview notice, its own reason, or the filed-application note.
	 *
	 * @param string               $status The registry status.
	 * @param array<string, mixed> $entry  The network's `{state, reason}`.
	 *
	 * @return string The message.
	 */
	private function readinessMessage(string $status, array $entry): string {
		if ($status === 'limited') {
			return self::PREVIEW_MESSAGE;
		}

		$message = trim((string)($entry['reason'] ?? ''));
		if ($message === '' && $status === 'configured') {
			return 'A developer application is filed for this network in the credential broker.';
		}

		return $message;
	}//end readinessMessage()

	/**
	 * The event class to instantiate, or null when integriq does not ship it.
	 *
	 * @param string $eventClass The fully qualified class name, without a leading backslash.
	 *
	 * @return string|null The class name to instantiate, or null when absent.
	 *
	 * @spec openspec/changes/archive/2026-11-28-adopt-connection-registry/specs/admin-settings/spec.md#requirement-req-as-132-pipelinq-reports-what-its-own-checks-observe
	 */
	protected function resolveEventClass(string $eventClass): ?string {
		$qualified = '\\' . $eventClass;
		if (class_exists($qualified) === false) {
			return null;
		}

		return $qualified;
	}//end resolveEventClass()
}//end class
