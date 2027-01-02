<?php

/**
 * Pipelinq HeldDrainRequest.
 *
 * What a drain of one held schema is asked to do.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\WebForm
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/website-enquiry-intake/spec.md#requirement-held-website-messages-are-drained-into-the-destination-their-form-names
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\WebForm;

/**
 * A request to drain the open objects of one held schema.
 *
 * @spec openspec/specs/website-enquiry-intake/spec.md#requirement-held-website-messages-are-drained-into-the-destination-their-form-names
 */
final class HeldDrainRequest {
	/**
	 * Constructor.
	 *
	 * @param string               $register    The register id or slug.
	 * @param string               $schema      The held schema id or slug.
	 * @param string               $keyProperty The property naming the form a held object came from.
	 * @param array<string, mixed> $openFilter  Property filters that select the still-open objects.
	 * @param bool                 $apply       True to submit and delete; false to report only.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) $apply chooses between a dry run and the real drain.
	 */
	public function __construct(
		public readonly string $register,
		public readonly string $schema,
		public readonly string $keyProperty,
		public readonly array $openFilter,
		public readonly bool $apply,
	) {
	}//end __construct()
}//end class
