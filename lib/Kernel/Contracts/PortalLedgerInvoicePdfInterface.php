<?php

/**
 * Contract of PortalLedgerInvoicePdf
 *
 * The PDF of a bookkeeping invoice the portal offers for download.
 *
 * @category  Kernel
 * @package   OCA\Pipelinq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Kernel\Contracts;

/**
 * Contract of PortalLedgerInvoicePdf: the PDF of one bookkeeping invoice.
 *
 * @category Kernel
 * @package  OCA\Pipelinq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/specify-capability-rows/specs/customer-portal/spec.md#requirement-a-client-sees-their-own-invoices-contracts-orders-and-quotes
 */
interface PortalLedgerInvoicePdfInterface {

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
	public function pdfFor(string $invoiceId): ?array;
}//end interface
