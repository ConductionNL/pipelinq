<?php

/**
 * Pipelinq ShillinqArInvoices.
 *
 * Where shillinq keeps its accounts-receivable invoices, and how to tell
 * whether shillinq is installed at all.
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
 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-attribution-closes-on-a-paid-invoice-or-on-a-won-lead-and-the-report-says-which
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

/**
 * The register, schema and probe class of shillinq's AR invoices.
 *
 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-attribution-closes-on-a-paid-invoice-or-on-a-won-lead-and-the-report-says-which
 */
final class ShillinqArInvoices {
	/**
	 * Shillinq's register slug.
	 *
	 * @var string
	 */
	public const REGISTER = 'shillinq';

	/**
	 * The AR invoice schema slug shillinq declares.
	 *
	 * @var string
	 */
	public const SCHEMA = 'ARInvoice';

	/**
	 * A class that exists exactly when shillinq is installed.
	 *
	 * @var string
	 */
	public const PROBE_CLASS = 'OCA\\Shillinq\\AppInfo\\Application';
}//end class
