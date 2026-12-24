<?php

/**
 * Pipelinq PortalRequestSteps.
 *
 * The steps a client walks through when filing a request in the customer
 * portal (board conduction/PtTicketNew): kind and details, attachments, send.
 *
 * @category Portal
 * @package  OCA\Pipelinq\Portal
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/portal-request-types/specs/portal-contribution/spec.md#requirement-a-client-request-names-its-type-and-the-fields-of-that-type
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Portal;

/**
 * Declares the createRequest action's steps and its attachments field.
 *
 * The attachments are the ticket's existing `attachmentIds`, declared as a
 * portal file field: the portal uploads the files after the ticket is made
 * and never takes the field from the request body.
 *
 * @spec openspec/changes/portal-request-types/specs/portal-contribution/spec.md#requirement-a-client-request-names-its-type-and-the-fields-of-that-type
 */
final class PortalRequestSteps {
	/**
	 * The ticket field that holds the files a client attaches.
	 */
	public const ATTACHMENTS = 'attachmentIds';

	/**
	 * The largest file a client may attach, in megabytes.
	 */
	public const MAX_SIZE_MB = 20;

	/**
	 * The form config of the attachments field.
	 *
	 * @return array<string, mixed> The file field config.
	 *
	 * @spec openspec/changes/portal-request-types/specs/portal-contribution/spec.md#requirement-a-client-request-names-its-type-and-the-fields-of-that-type
	 */
	public static function attachmentsConfig(): array {
		return [
			'label' => 'Bijlagen',
			'help' => 'Een schermafbeelding of logbestand helpt ons het snelst. Niet verplicht.',
			'type' => 'file',
			'multiple' => true,
			'maxSizeMb' => self::MAX_SIZE_MB,
		];
	}//end attachmentsConfig()

	/**
	 * The fields of the first step: the kind and what it asks, subject,
	 * description and the PtTicketNew details. Category is not on the board;
	 * it stays last so a portal that still shows it keeps it.
	 *
	 * @var array<int, string>
	 */
	public const DETAIL_FIELDS = [
		'requestType', 'environment', 'affectedApp', 'topic', 'appToInstall',
		'title', 'description', 'noticedAt', 'impactScope', 'desiredStart', 'category',
	];

	/**
	 * The steps: the kind and its details, then attachments, then a review
	 * titled Verstuur.
	 *
	 * @return array<int, array<string, mixed>> The steps, in order.
	 *
	 * @spec openspec/changes/portal-request-types/specs/portal-contribution/spec.md#requirement-a-client-request-names-its-type-and-the-fields-of-that-type
	 */
	public static function steps(): array {
		return [
			['id' => 'details', 'title' => 'Soort en details', 'fields' => self::DETAIL_FIELDS],
			['id' => 'attachments', 'title' => 'Bijlagen', 'fields' => [self::ATTACHMENTS]],
			['id' => 'send', 'title' => 'Verstuur', 'review' => true],
		];
	}//end steps()

	/**
	 * The createRequest action with the attachments field and the steps.
	 *
	 * @param array<string, mixed> $action The action without them.
	 *
	 * @return array<string, mixed> The action.
	 *
	 * @spec openspec/changes/portal-request-types/specs/portal-contribution/spec.md#requirement-a-client-request-names-its-type-and-the-fields-of-that-type
	 */
	public static function withSteps(array $action): array {
		$action['fields'][] = self::ATTACHMENTS;
		$action['fieldConfigs'][self::ATTACHMENTS] = self::attachmentsConfig();
		$action['steps'] = self::steps();
		return $action;
	}//end withSteps()
}//end class
