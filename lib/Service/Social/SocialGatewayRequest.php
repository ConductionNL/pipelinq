<?php

/**
 * Pipelinq SocialGatewayRequest.
 *
 * One call to a social network through the credential broker.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Social
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/social-posts/spec.md#requirement-publishing-runs-on-a-timed-job-one-account-at-a-time
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Social;

/**
 * What a social gateway call asks for: the credential, the network's method and path, and the rest of the request.
 *
 * @spec openspec/specs/social-posts/spec.md#requirement-publishing-runs-on-a-timed-job-one-account-at-a-time
 */
final class SocialGatewayRequest {
	/**
	 * Constructor.
	 *
	 * @param string                $credentialRef The broker credential UUID stored on the account.
	 * @param string                $method        The HTTP method the network's API documents.
	 * @param string                $path          The provider-relative PATH. Never a URL: the host is the broker's.
	 * @param array<string, string> $headers       Extra headers, minus the ones the broker owns.
	 * @param string|null           $body          The raw request body, or null.
	 * @param string|null           $actingUserId  The account owner, asserted on the sessionless job path (ADR-099).
	 */
	public function __construct(
		public readonly string $credentialRef,
		public readonly string $method,
		public readonly string $path,
		public readonly array $headers = [],
		public readonly ?string $body = null,
		public readonly ?string $actingUserId = null,
	) {
	}//end __construct()
}//end class
