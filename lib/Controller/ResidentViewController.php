<?php
/**
 * Pipelinq ResidentViewController.
 *
 * What the resident will read of a ticket, for the preview on TicketDetail
 * (portal-resident-view-preview). The panels are built by the portal's own
 * code: the bespoke resident portal through PortalRequestService, the
 * organisation portal (portaliq) through pipelinq's PortalContributionProvider.
 * So the preview changes the moment the portal changes.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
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
 * @spec openspec/specs/resident-view-preview/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\PortalContributionInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalRequestServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalTenantServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCA\Pipelinq\Service\Support\PortalTenantDefaults;
use OCP\App\IAppManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Answers the resident's view of one ticket.
 *
 * @spec openspec/specs/resident-view-preview/spec.md
 */
class ResidentViewController extends Controller {
	use \OCA\Pipelinq\Service\Support\ResidentObjectService;
	use \OCA\Pipelinq\Service\Support\ResidentTicketLookup;

	/**
	 * Ticket fields the bespoke portal reads (see PortalRequestService::presentDetail()).
	 * `assignee` is added when the portal shows the handler's name.
	 */
	private const BESPOKE_FIELDS = [
		'caseReference',
		'reference',
		'title',
		'category',
		'status',
		'occurredAt',
		'description',
		'customerMessage',
		'portalReplies',
	];

	/**
	 * Keys that identify a ticket rather than say something about it.
	 */
	private const IDENTIFIERS = ['@self', 'id', 'uuid', 'ticketType'];

	/**
	 * Constructor.
	 *
	 * @param IRequest                   $request  The request.
	 * @param TicketServiceInterface              $tickets  Register and schema of the ticket supertype, and OpenRegister.
	 * @param PortalRequestServiceInterface       $requests The resident portal's request presenter.
	 * @param PortalContributionInterface $portal   pipelinq's contribution to portaliq.
	 * @param PortalTenantServiceInterface        $tenants  The portal tenant settings.
	 * @param IAppManager                $apps     Whether portaliq is installed.
	 */
	public function __construct(
		IRequest $request,
		private readonly TicketServiceInterface $tickets,
		private readonly PortalRequestServiceInterface $requests,
		private readonly PortalContributionInterface $portal,
		private readonly PortalTenantServiceInterface $tenants,
		private readonly IAppManager $apps,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The resident's view of a ticket.
	 *
	 * The ticket is read through OpenRegister as the calling user: a ticket
	 * they may not read answers 404 with no data, so the preview never shows
	 * more than the handler can already see.
	 *
	 * @param string $id The ticket id.
	 *
	 * @return JSONResponse `{bespoke, portaliq, internalFields}`, or 404.
	 *
	 * @spec openspec/specs/resident-view-preview/spec.md#requirement-the-preview-respects-the-handlers-own-rights-req-rvp-003
	 *
	 * @no-admin-idor-exempt The ticket is read through OpenRegister as the calling user with RBAC on, so a
	 *   ticket the caller may not read answers 404 with no data.
	 */
	#[NoAdminRequired]
	public function show(string $id = ''): JSONResponse {
		if ($this->tickets->isConfigured() === false) {
			return new JSONResponse(['error' => 'Tickets are not configured'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		$ticket = $this->findTicket(id: $id);
		if ($ticket === null) {
			return new JSONResponse(['error' => 'Ticket not found'], Http::STATUS_NOT_FOUND);
		}

		$data   = $ticket->getObject();
		$expose = ($this->tenants->getConfig(PortalTenantDefaults::DEFAULT_TENANT)['exposeAssigneeName'] ?? false) === true;

		$bespoke = $this->requests->previewDetail(ticket: $data, exposeAssigneeName: $expose);
		$shown   = $this->bespokeShown(bespoke: $bespoke, expose: $expose);

		$portaliq = $this->portaliqPanel(ticket: $data);
		if ($portaliq !== null) {
			$shown = array_merge($shown, array_keys($portaliq['fields']));
		}

		return new JSONResponse(
			[
				'bespoke'        => $bespoke,
				'portaliq'       => $portaliq,
				'internalFields' => $this->internalFields(ticket: $data, shown: $shown),
			]
		);
	}//end show()

	/**
	 * The fields the bespoke panel shows.
	 *
	 * @param mixed $bespoke The bespoke preview, null when there is none.
	 * @param bool  $expose  Whether the assignee name is exposed.
	 *
	 * @return array<int, string>
	 */
	private function bespokeShown(mixed $bespoke, bool $expose): array {
		$shown = [];
		if ($bespoke !== null) {
			$shown = self::BESPOKE_FIELDS;
			if ($expose === true) {
				$shown[] = 'assignee';
			}
		}

		return $shown;
	}//end bespokeShown()

	/**
	 * What an organisation's contact reads of the ticket in portaliq.
	 *
	 * Built from the `client` contribution: the collection whose filter
	 * matches the ticket's type, keeping only its whitelisted fields.
	 *
	 * @param array<string, mixed> $ticket The ticket.
	 *
	 * @return array{label: string, fields: array<string, mixed>}|null The panel, or null.
	 *
	 * @spec openspec/specs/resident-view-preview/spec.md#requirement-the-preview-shows-the-organisation-portal-too-req-rvp-002
	 */
	private function portaliqPanel(array $ticket): ?array {
		if (trim((string)($ticket['client'] ?? '')) === '' || $this->apps->isInstalled('portaliq') === false) {
			return null;
		}

		$contribution = $this->portal->getContribution(subject: ['audience' => 'client']);
		foreach (($contribution['collections'] ?? []) as $collection) {
			if (self::isTicketCollection(collection: $collection, ticket: $ticket) === true) {
				return self::panelOf(collection: $collection, ticket: $ticket);
			}
		}

		return null;
	}//end portaliqPanel()

	/**
	 * Whether a portal collection lists tickets of this ticket's type.
	 *
	 * @param array<string, mixed> $collection The portal collection.
	 * @param array<string, mixed> $ticket     The ticket.
	 *
	 * @return bool True when the collection shows this kind of ticket.
	 */
	private static function isTicketCollection(array $collection, array $ticket): bool {
		return ($collection['schema'] ?? '') === 'ticket'
			&& ($collection['filter']['ticketType'] ?? null) === ($ticket['ticketType'] ?? null);
	}//end isTicketCollection()

	/**
	 * The panel the resident sees: the collection's label and the ticket's values for its fields.
	 *
	 * @param array<string, mixed> $collection The portal collection.
	 * @param array<string, mixed> $ticket     The ticket.
	 *
	 * @return array{label: string, fields: array<string, mixed>} The panel.
	 */
	private static function panelOf(array $collection, array $ticket): array {
		$fields = [];
		foreach (($collection['fields'] ?? []) as $field) {
			$fields[$field] = ($ticket[$field] ?? null);
		}

		return ['label' => (string)($collection['label'] ?? ''), 'fields' => $fields];
	}//end panelOf()

	/**
	 * The ticket fields with a value that no portal shows.
	 *
	 * @param array<string, mixed> $ticket The ticket.
	 * @param array<int, string>   $shown  The fields a panel shows.
	 *
	 * @return array<int, string> The internal field names, sorted.
	 */
	private function internalFields(array $ticket, array $shown): array {
		$internal = [];
		foreach ($ticket as $key => $value) {
			if (self::isShown(key: $key, shown: $shown) === false && self::hasValue(value: $value) === true) {
				$internal[] = (string)$key;
			}
		}

		sort($internal);

		return $internal;
	}//end internalFields()

	/**
	 * Whether a ticket field is an identifier or on a panel, so it is not internal.
	 *
	 * @param int|string         $key   The field name, as the ticket array keys it.
	 * @param array<int, string> $shown The fields a panel shows.
	 *
	 * @return bool
	 */
	private static function isShown(int|string $key, array $shown): bool {
		return in_array($key, self::IDENTIFIERS, true) === true || in_array($key, $shown, true) === true;
	}//end isShown()

	/**
	 * Whether a ticket field holds a value: not null, not an empty string and not an empty list.
	 *
	 * @param mixed $value The field's value.
	 *
	 * @return bool
	 */
	private static function hasValue(mixed $value): bool {
		return $value !== null && $value !== '' && $value !== [];
	}//end hasValue()
}//end class
