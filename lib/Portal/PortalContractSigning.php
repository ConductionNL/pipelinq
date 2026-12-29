<?php

/**
 * Signing or refusing a contract in the customer portal.
 *
 * @category Portal
 * @package  OCA\Pipelinq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Portal;

/**
 * Board conduction/PtContractSign: `signContract` (the confirmation and the
 * name as a signature) and `refuseContract` (a reason) on a contract of the
 * client's own that waits for its signature. Both ask portaliq's
 * `clientRole: administrator`, so only someone who looks after the portal for
 * the organisation may invoke them; pipelinq's receiver checks again that the
 * contract is the client's.
 *
 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
 */
final class PortalContractSigning {

	/**
	 * The collection the actions attach to.
	 *
	 * @var string
	 */
	public const COLLECTION = 'clientContracts';

	/**
	 * The confirmation the signer ticks, in the words on the form; stored in
	 * these words on the signed contract.
	 *
	 * @var string
	 */
	public const CONFIRMATION = 'Ik heb dit document gelezen en ik onderteken het';

	/**
	 * The signature status of a contract that waits for the client.
	 *
	 * @var string
	 */
	public const AWAITING = 'awaiting';

	/**
	 * The portal role that may sign for the organisation.
	 *
	 * @var string
	 */
	private const ROLE = 'administrator';

	/**
	 * The fields of the sign form: the contract, the confirmation and the signer's name.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private const SIGN_FIELDS = [
		'contract' => ['visible' => false, 'required' => true],
		'confirmed' => ['label' => self::CONFIRMATION, 'widget' => 'tick', 'required' => true],
		'signedName' => [
			'label' => 'Je naam',
			'required' => true,
			'size' => 'medium',
			'help' => 'Zoals hij onder het contract komt te staan, met de datum van vandaag.',
		],
	];

	/**
	 * The "Ondertekenen" card's words in English.
	 *
	 * @var array<string, mixed>
	 */
	private const CARD_WORDS_EN = [
		'label' => 'Sign',
		'textTemplate' => 'You sign for {clientName}, as an administrator of the portal.',
		'buttonTemplate' => 'Sign',
		'secondary' => ['label' => 'Rather not sign?', 'button' => 'Refuse with this reason'],
	];

	/**
	 * `signContract`: the confirmation ticked and the signer's name.
	 *
	 * @return array<string, mixed> The action declaration.
	 *
	 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
	 */
	public static function signAction(): array {
		return self::rowAction(id: 'signContract', endpoint: 'sign') + [
			'label' => 'Onderteken',
			'fields' => ['contract', 'confirmed', 'signedName'],
			'requiredFields' => ['confirmed', 'signedName'],
			'fieldConfigs' => self::SIGN_FIELDS,
			'submitLabel' => 'Onderteken',
			'successMessage' => 'Bedankt. Je hebt het contract ondertekend.',
		];
	}//end signAction()

	/**
	 * `refuseContract`: the reason the client refuses.
	 *
	 * @return array<string, mixed> The action declaration.
	 *
	 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
	 */
	public static function refuseAction(): array {
		return self::rowAction(id: 'refuseContract', endpoint: 'refuse') + [
			'label' => 'Weiger met deze reden',
			'fields' => ['contract', 'refusalReason'],
			'requiredFields' => ['refusalReason'],
			'fieldConfigs' => [
				'contract' => ['visible' => false, 'required' => true],
				'refusalReason' => ['label' => 'Waarom weiger je?', 'widget' => 'textarea', 'required' => true],
			],
			'submitLabel' => 'Weiger met deze reden',
			'successMessage' => 'Je hebt het contract geweigerd. We nemen contact met je op.',
		];
	}//end refuseAction()

	/**
	 * The row actions `clientContracts` names, so a contract's table row and
	 * its card can offer them.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
	 */
	public static function rowActionIds(): array {
		return ['signContract', 'refuseContract'];
	}//end rowActionIds()

	/**
	 * The "Ondertekenen" card under the contract (portaliq's `detailAction`):
	 * its button opens the sign form, on a contract that awaits signature.
	 *
	 * @return array<string, mixed> The card declaration.
	 *
	 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
	 */
	public static function detailAction(): array {
		return [
			'action' => 'signContract',
			'label' => 'Ondertekenen',
			'textTemplate' => 'Je tekent namens {clientName}, daartoe gemachtigd als beheerder van het portaal.',
			'buttonTemplate' => 'Onderteken',
			'secondary' => ['action' => 'refuseContract', 'label' => 'Liever niet tekenen?', 'button' => 'Weiger met deze reden'],
			'labels' => ['en' => self::CARD_WORDS_EN],
		];
	}//end detailAction()

	/**
	 * What both actions share: the row, the scope, the role and when they are offered.
	 *
	 * @param string $id       The action id.
	 * @param string $endpoint The last segment of pipelinq's receiver.
	 *
	 * @return array<string, mixed>
	 */
	private static function rowAction(string $id, string $endpoint): array {
		return [
			'id' => $id,
			'endpoint' => '/index.php/apps/pipelinq/api/portal/contracts/' . $endpoint,
			'method' => 'POST',
			'rowField' => 'contract',
			// Only a contract that waits for the client; portaliq refuses it elsewhere.
			'rowWhen' => ['field' => 'signatureStatus', 'in' => [self::AWAITING]],
			'scopeClaim' => 'clientId',
			'clientRole' => self::ROLE,
		];
	}//end rowAction()
}//end class
