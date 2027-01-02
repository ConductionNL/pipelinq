<?php

/**
 * The client's quotes in the customer portal, and accepting one.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-accepts-their-own-quote-in-the-portal
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Portal;

/**
 * Board zuidwaard/PtQuoteAccept: the quotes a client was sent, read in the
 * portal, and `acceptQuote` on a sent one: three statements ticked and the
 * client's name as a signature. Scoped by the client the portal account
 * names (`clientId`), so a client reads and accepts only their own quotes;
 * pipelinq's receiver checks that again from the signed assertion.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-accepts-their-own-quote-in-the-portal
 */
final class PortalQuotes {
	/**
	 * The collection id.
	 *
	 * @var string
	 */
	public const COLLECTION = 'myQuotes';

	/**
	 * What every signing action shares: posted, on the client's own quote row.
	 *
	 * @var array<string, mixed>
	 */
	private const SIGNING_BASE = [
		'method' => 'POST',
		'attachTo' => ['app' => 'pipelinq', 'schema' => 'salesQuote', 'collection' => self::COLLECTION],
		'rowField' => 'quote',
		'scopeClaim' => 'clientId',
	];

	/**
	 * The statements the client ticks, by field, in the words on the form;
	 * stored in these words on the accepted quote.
	 *
	 * @var array<string, string>
	 */
	public const STATEMENTS = [
		'statementRead' => 'Ik heb de offerte gelezen en de prijs is me duidelijk.',
		'statementTerms' => 'Ik ga akkoord met de algemene voorwaarden.',
		'statementPayment' => 'Ik ga akkoord met de betaaltermijnen in de offerte.',
	];

	/**
	 * The one statement the client ticks when signing in the portal, in the
	 * words of portaliq's sign dialog (board conduction/PtContractSign).
	 *
	 * @var string
	 */
	public const SIGN_STATEMENT = 'Ik heb dit document gelezen en ik onderteken het.';

	/**
	 * The lines collection id.
	 *
	 * @var string
	 */
	public const LINES = 'myQuoteLines';

	/**
	 * The quote fields the client reads.
	 *
	 * @var array<int, string>
	 */
	private const FIELDS = [
		'number',
		'title',
		'status',
		'version',
		'sentAt',
		'expiresAt',
		'paymentTerm',
		'subtotal',
		'vatAmount',
		'total',
		'acceptedAt',
		'acceptedName',
		'openedAt',
	];

	/**
	 * The fields the quote's detail card shows, in order.
	 *
	 * @var array<int, string>
	 */
	private const DETAIL_FIELDS = [
		'number',
		'title',
		'version',
		'sentAt',
		'expiresAt',
		'paymentTerm',
		'subtotal',
		'vatAmount',
		'total',
		'status',
		'acceptedAt',
		'acceptedName',
	];

	/**
	 * What the client reads for each quote status.
	 *
	 * @var array<string, string>
	 */
	private const STATUS_LABELS = [
		'draft' => 'In voorbereiding',
		'sent' => 'Wacht op jouw akkoord',
		'accepted' => 'Akkoord gegeven',
		'rejected' => 'Afgewezen',
		'expired' => 'Verlopen',
		'ordered' => 'In opdracht',
	];

	/**
	 * The client's quotes.
	 *
	 * @return array<string, mixed> The collection declaration.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-accepts-their-own-quote-in-the-portal
	 */
	public static function collection(): array {
		return self::identity() + [
			'columns' => self::columns(),
			'detail' => self::detail(),
			'fieldConfigs' => self::fieldConfigs(),
			'defaultSort' => ['field' => 'sentAt', 'direction' => 'desc'],
		];
	}//end collection()

	/**
	 * What the quotes collection reads and how it is scoped to the client.
	 *
	 * @return array<string, mixed>
	 */
	private static function identity(): array {
		return [
			'id' => self::COLLECTION,
			'register' => 'pipelinq',
			'schema' => 'salesQuote',
			'scopeField' => 'client',
			'scopeClaim' => 'clientId',
			// A quote reaches the client once it is sent: never a draft
			// (portaliq reads a list filter as one of its values, as OpenRegister does).
			'filter' => ['status' => ['sent', 'accepted', 'rejected', 'expired', 'ordered']],
			// The page's own name, so the table needs no second heading.
			'label' => 'Offertes',
			'listable' => true,
			'fields' => self::FIELDS,
			// Portaliq writes the first time the client opens a quote, so
			// the lead and quote pages read "door de klant geopend op ...".
			'openedAtField' => 'openedAt',
		];
	}//end identity()

	/**
	 * The table columns.
	 *
	 * @return array<mixed>
	 */
	private static function columns(): array {
		return [
			['field' => 'number', 'label' => 'Offerte', 'render' => 'text'],
			['field' => 'title', 'label' => 'Omschrijving', 'render' => 'text'],
			['field' => 'sentAt', 'label' => 'Verstuurd', 'render' => 'date'],
			['field' => 'expiresAt', 'label' => 'Geldig tot', 'render' => 'date'],
			['field' => 'total', 'label' => 'Totaal', 'render' => 'currency'],
			['field' => 'status', 'label' => 'Status', 'render' => 'badge'],
		];
	}//end columns()

	/**
	 * The detail card.
	 *
	 * @return array<mixed>
	 */
	private static function detail(): array {
		return [
			'layout' => 'card',
			'fields' => self::DETAIL_FIELDS,
		];
	}//end detail()

	/**
	 * Field labels and formats.
	 *
	 * @return array<mixed>
	 */
	private static function fieldConfigs(): array {
		return [
			'status' => [
				'valueLabels' => self::STATUS_LABELS,
			],
			'version' => ['label' => 'Versie'],
			'paymentTerm' => ['label' => 'Betaling'],
			'subtotal' => ['label' => 'Subtotaal', 'format' => 'eur'],
			'vatAmount' => ['label' => 'Btw', 'format' => 'eur'],
			'acceptedAt' => ['label' => 'Akkoord gegeven op'],
			'acceptedName' => ['label' => 'Akkoord gegeven door'],
		];
	}//end fieldConfigs()


	/**
	 * The lines of the client's quotes, read through their quote's client
	 * (a line names its quote, the quote its client).
	 *
	 * @return array<string, mixed> The collection declaration.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-accepts-their-own-quote-in-the-portal
	 */
	public static function linesCollection(): array {
		return [
			'id' => self::LINES,
			'register' => 'pipelinq',
			'schema' => 'salesQuoteLine',
			'scopeField' => 'quote',
			'scopeClaim' => 'clientId',
			'via' => self::linesVia(),
			'label' => 'Wat je krijgt',
			'listable' => true,
			'fields' => ['quote', 'name', 'description', 'quantity', 'unitPrice', 'discount', 'total', 'sortOrder'],
		] + self::linesDisplay();
	}//end linesCollection()

	/**
	 * The one-hop scope of a quote line: it is the client's when its quote's client is.
	 *
	 * @return array<string, string>
	 */
	private static function linesVia(): array {
		return [
			'register' => 'pipelinq',
			'schema' => 'salesQuote',
			'scopeField' => 'client',
			'targetField' => 'id',
			'match' => 'scopeField',
		];
	}//end linesVia()

	/**
	 * How the quote lines are listed, summed and sorted.
	 *
	 * @return array<string, mixed>
	 */
	private static function linesDisplay(): array {
		return [
			'columns' => [
				['field' => 'name', 'label' => 'Omschrijving', 'render' => 'text'],
				['field' => 'quantity', 'label' => 'Aantal', 'render' => 'text'],
				['field' => 'unitPrice', 'label' => 'Prijs', 'render' => 'currency'],
				['field' => 'total', 'label' => 'Bedrag', 'render' => 'currency'],
			],
			'sums' => [
				['label' => 'Subtotaal', 'field' => 'total'],
			],
			'defaultSort' => ['field' => 'sortOrder', 'direction' => 'asc'],
		];
	}//end linesDisplay()

	/**
	 * The page one quote opens on (board zuidwaard/PtQuoteAccept): the
	 * quote's title as the heading, its facts, its lines with their
	 * subtotal, and the accept form while it waits. Out of the menu.
	 *
	 * @return array<string, mixed> The page declaration.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-accepts-their-own-quote-in-the-portal
	 */
	public static function recordPage(): array {
		return [
			'id' => 'quote',
			'label' => 'Offerte',
			'group' => 'Offertes',
			'menu' => false,
			'record' => ['collection' => self::COLLECTION, 'titleFields' => ['title'], 'heading' => 'record'],
			'blocks' => [
				['type' => 'detail', 'collection' => self::COLLECTION],
				['type' => 'collection', 'collection' => self::LINES, 'recordField' => 'quote'],
			],
		];
	}//end recordPage()

	/**
	 * The page of the client's quotes: the list; a quote opens on its own page.
	 *
	 * @return array<string, mixed> The page declaration.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-accepts-their-own-quote-in-the-portal
	 */
	public static function page(): array {
		return [
			'id' => 'quotes',
			'label' => 'Offertes',
			'group' => 'Offertes',
			// A quote opens on its own page (`quote`), with its lines.
			'blocks' => [
				['type' => 'collection', 'collection' => self::COLLECTION],
			],
		];
	}//end page()

	/**
	 * `acceptQuote`: on a sent quote of the client's own, the three
	 * statements and the name as a signature; pipelinq writes them with the
	 * moment and moves the quote along its `accept` transition.
	 *
	 * @return array<string, mixed> The action declaration.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-accepts-their-own-quote-in-the-portal
	 */
	public static function acceptAction(): array {
		return [
			'id' => 'acceptQuote',
			'label' => 'Akkoord geven',
			'endpoint' => '/index.php/apps/pipelinq/api/portal/quotes/accept',
			'method' => 'POST',
			'attachTo' => ['app' => 'pipelinq', 'schema' => 'salesQuote', 'collection' => self::COLLECTION],
			'rowField' => 'quote',
			// Only a quote that waits for the client; portaliq refuses it elsewhere.
			'rowWhen' => ['field' => 'status', 'in' => ['sent']],
			'scopeClaim' => 'clientId',
			'fields' => ['quote', ...array_keys(self::STATEMENTS), 'acceptedName'],
			'requiredFields' => [...array_keys(self::STATEMENTS), 'acceptedName'],
			'fieldConfigs' => self::acceptFieldConfigs(),
			'submitLabel' => 'Akkoord geven op deze offerte',
			'successMessage' => 'Bedankt voor je akkoord. We bellen je voor een montagedatum.',
		];
	}//end acceptAction()

	/**
	 * The field settings of the accept form: the hidden quote, one tick per statement and the signature.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function acceptFieldConfigs(): array {
		$fieldConfigs = ['quote' => ['visible' => false, 'required' => true]];
		foreach (self::STATEMENTS as $field => $words) {
			$fieldConfigs[$field] = ['label' => $words, 'widget' => 'tick', 'required' => true];
		}

		$fieldConfigs['acceptedName'] = [
			'label' => 'Je naam, als handtekening',
			'required' => true,
			'size' => 'medium',
			'help' => 'Wij slaan je akkoord op met datum en tijd.',
		];

		return $fieldConfigs;
	}//end acceptFieldConfigs()
	/**
	 * The portal's signing contract on a quote: `sign`, `decline` and
	 * `viewDocument` (portaliq docs/operations/signing-a-document.md). The
	 * client reads the quote's PDF in the dialog, ticks that they read and sign
	 * it, or declines with a reason (board conduction/PtContractSign).
	 *
	 * @return array<int, array<string, mixed>> The three endpoint row actions.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-signs-or-declines-their-own-quote-in-the-portal
	 */
	public static function signingActions(): array {
		return [
			self::signingAction(id: 'sign', label: 'Ondertekenen') + [
				'fields' => ['quote', 'consent'],
				'requiredFields' => ['consent'],
			],
			self::signingAction(id: 'decline', label: 'Weigeren') + [
				'fields' => ['quote', 'reason'],
				'requiredFields' => ['reason'],
			],
			self::signingAction(id: 'viewDocument', label: 'Document bekijken') + ['fields' => ['quote']],
		];
	}//end signingActions()

	/**
	 * A signing action without its fields. `sign` and `decline` show on a sent
	 * quote only; `viewDocument` (the `document` endpoint) has no rowWhen, so a
	 * signed contract stays readable.
	 *
	 * @param string $id    The action id.
	 * @param string $label The button label.
	 *
	 * @return array<string, mixed> The action without its fields.
	 */
	private static function signingAction(string $id, string $label): array {
		$action = self::SIGNING_BASE;
		$path   = 'document';
		if ($id !== 'viewDocument') {
			$action['rowWhen'] = ['field' => 'status', 'in' => ['sent']];
			$path = $id;
		}

		return $action + ['id' => $id, 'label' => $label, 'endpoint' => '/index.php/apps/pipelinq/api/portal/quotes/'.$path];
	}//end signingAction()
}//end class
