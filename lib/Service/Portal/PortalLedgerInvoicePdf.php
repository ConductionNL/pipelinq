<?php

/**
 * Pipelinq PortalLedgerInvoicePdf.
 *
 * The PDF of a bookkeeping invoice for the portal. The bookkeeping app
 * (shillinq) owns the invoice and its document: this reads the AR invoice
 * row and hands it to shillinq's own invoice PDF generator in process, so
 * the client downloads the same PDF shillinq mails. Without shillinq, without
 * its document app, or for an id shillinq does not hold, there is no PDF and
 * the caller keeps its plain descriptor.
 *
 * The caller has already checked the portal account's scope (the invoice is
 * one of PortalLedgerInvoices' rows for that account), so the row is read as
 * the system: a portal account is not a Nextcloud user.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Portal
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/specify-capability-rows/specs/customer-portal/spec.md#requirement-a-client-sees-their-own-invoices-contracts-orders-and-quotes
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Portal;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Service\ShillinqInvoiceReader;
use OCA\Pipelinq\Util\PayloadToArray;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The PDF of one bookkeeping invoice, made by the bookkeeping app.
 *
 * @spec openspec/changes/specify-capability-rows/specs/customer-portal/spec.md#requirement-a-client-sees-their-own-invoices-contracts-orders-and-quotes
 */
class PortalLedgerInvoicePdf {
	use PayloadToArray;

	/**
	 * The bookkeeping app's invoice PDF generator, resolved by name.
	 *
	 * @var string
	 */
	public const GENERATOR = 'OCA\\Shillinq\\Kernel\\Contracts\\InvoicePdfGeneratorInterface';

	/**
	 * The acting user the document app records for a portal download.
	 *
	 * @var string
	 */
	public const ACTING_USER = 'system';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves OpenRegister and shillinq by name.
	 * @param LoggerInterface    $logger    Logger.
	 * @param IAppManager        $apps      Whether OpenRegister is installed.
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/customer-portal/spec.md#requirement-a-client-sees-their-own-invoices-contracts-orders-and-quotes
	 */
	public function __construct(
		private ContainerInterface $container,
		private LoggerInterface $logger,
		private IAppManager $apps,
	) {
	}//end __construct()

	/**
	 * The PDF of one bookkeeping invoice, or null when the bookkeeping app
	 * cannot make it. The caller has already checked that the portal account
	 * may see the invoice.
	 *
	 * @param string $invoiceId The bookkeeping invoice id.
	 *
	 * @return array{filename: string, pdf: string}|null The file name and the PDF bytes, or null.
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/customer-portal/spec.md#requirement-a-client-sees-their-own-invoices-contracts-orders-and-quotes
	 */
	public function pdfFor(string $invoiceId): ?array {
		if ($invoiceId === '' || $this->bookkeepingInstalled() === false || $this->apps->isInstalled('openregister') === false) {
			return null;
		}

		try {
			$generator = $this->container->get(self::GENERATOR);
			if ($generator->documentsAvailable() !== true) {
				return null;
			}

			$invoice = $this->invoiceRow(invoiceId: $invoiceId);
			if ($invoice === null) {
				return null;
			}

			$made = $generator->generatePdf(
				invoice: $invoice,
				lines: (array)($invoice['invoiceLines'] ?? []),
				context: ['userId' => self::ACTING_USER]
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'PortalLedgerInvoicePdf: the invoice PDF could not be made',
				['invoiceId' => $invoiceId, 'exception' => $e->getMessage()]
			);
			return null;
		}//end try

		$pdf = (string)($made['pdf'] ?? '');
		if ($pdf === '') {
			return null;
		}

		return ['filename' => $this->filename(made: $made, invoice: $invoice), 'pdf' => $pdf];
	}//end pdfFor()

	/**
	 * Whether the bookkeeping app is installed. Protected so a test can answer for it.
	 *
	 * @return bool True when shillinq is present.
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/customer-portal/spec.md#requirement-a-client-sees-their-own-invoices-contracts-orders-and-quotes
	 */
	protected function bookkeepingInstalled(): bool {
		return class_exists(ShillinqInvoiceReader::SHILLINQ_PROBE_CLASS);
	}//end bookkeepingInstalled()

	/**
	 * The AR invoice row, read as the system, or null when shillinq holds no such invoice.
	 *
	 * @param string $invoiceId The invoice id.
	 *
	 * @return array<string, mixed>|null The row.
	 */
	private function invoiceRow(string $invoiceId): ?array {
		$object = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService')->find(
			id: $invoiceId,
			options: new ObjectFindOptions(
				register: ShillinqInvoiceReader::SHILLINQ_REGISTER,
				schema: ShillinqInvoiceReader::AR_INVOICE_SCHEMA
			),
			_rbac: false,
			_multitenancy: false
		);
		if ($object === null) {
			return null;
		}

		$row = $this->toArray(value: $object);
		if ($row === []) {
			return null;
		}

		return $row;
	}//end invoiceRow()

	/**
	 * A safe download name: the generator's, else one from the invoice number.
	 *
	 * @param array<string, mixed> $made    What the generator answered.
	 * @param array<string, mixed> $invoice The AR invoice.
	 *
	 * @return string The file name.
	 */
	private function filename(array $made, array $invoice): string {
		$name = trim((string)($made['filename'] ?? ''));
		if ($name === '') {
			$name = 'invoice-' . trim((string)($invoice['invoiceNumber'] ?? 'invoice')) . '.pdf';
		}

		return (string)preg_replace('/[^A-Za-z0-9._-]/', '_', $name);
	}//end filename()
}//end class
