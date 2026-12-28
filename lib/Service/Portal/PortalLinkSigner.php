<?php

/**
 * Pipelinq booking portal: signed manage links.
 *
 * Signs and opens the HMAC-SHA256 tokens of the booking portal's reschedule
 * and cancel deep links. The signing key is minted once per instance and
 * kept in the app config, so a link issued today still verifies tomorrow.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Portal;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Util\Base64UrlDecode;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\Security\ISecureRandom;

/**
 * Signs and opens the booking portal's manage-link tokens.
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */
class PortalLinkSigner {
	use Base64UrlDecode;

	/**
	 * App-config key of the per-instance HMAC signing key.
	 *
	 * Lazily minted the first time a link is signed; reused across signs so
	 * a link issued today still verifies tomorrow.
	 *
	 * @var string
	 */
	private const SIGNING_KEY_CONFIG = 'appointment_portal_signing_key';

	/**
	 * Signed link expiry (30 days as per design.md).
	 *
	 * @var int
	 */
	private const LINK_TTL_DAYS = 30;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig    $appConfig    Where the signing key is kept.
	 * @param ITimeFactory  $time         The time factory (signed-link expiry).
	 * @param ISecureRandom $secureRandom The CSPRNG (signing-key minting).
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ITimeFactory $time,
		private readonly ISecureRandom $secureRandom,
	) {
	}//end __construct()

	/**
	 * Sign a manage-deep-link with HMAC-SHA256 and the configured TTL.
	 *
	 * @param string $bookingId  Booking UUID embedded in the payload.
	 * @param string $action     `reschedule` or `cancel`.
	 * @param string $customerId Customer UUID echoed back on cancel for the audit trail.
	 *
	 * @return string The dotted `<payload>.<signature>` token.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function sign(string $bookingId, string $action, string $customerId=''): string {
		$issuedAt  = $this->time->getTime();
		$expiresAt = ($issuedAt + (self::LINK_TTL_DAYS * 24 * 3600));

		$payload = [
			'bookingId'  => $bookingId,
			'action'     => $action,
			'customerId' => $customerId,
			'issuedAt'   => $issuedAt,
			'expiresAt'  => $expiresAt,
		];

		$encoded   = $this->base64UrlEncode(data: (string) json_encode($payload));
		$signature = $this->base64UrlEncode(data: hash_hmac('sha256', $encoded, $this->signingKey(), true));
		return ($encoded . '.' . $signature);
	}//end sign()

	/**
	 * Validate a signed link issued by {@see sign()}.
	 *
	 * Returns the decoded payload on success, or the string sentinel
	 * `'expired'` / `'invalid'` the caller maps to 410.
	 *
	 * @param string $token The presented token.
	 *
	 * @return array<string, mixed>|string The payload, `'expired'`, or `'invalid'`.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function open(string $token): array|string {
		$encoded = $this->verifiedLinkBody(token: $token);
		if ($encoded === null) {
			return 'invalid';
		}

		$decoded = json_decode((string) $this->base64UrlDecode(data: $encoded), true);
		if (is_array($decoded) === false || isset($decoded['expiresAt']) === false) {
			return 'invalid';
		}

		if ((int) $decoded['expiresAt'] < $this->time->getTime()) {
			return 'expired';
		}

		return $decoded;
	}//end open()

	/**
	 * The encoded payload of a token whose shape and signature check out.
	 *
	 * @param string $token The presented token.
	 *
	 * @return string|null The encoded payload, or null when the token is malformed or forged.
	 */
	private function verifiedLinkBody(string $token): ?string {
		$parts = explode('.', $token);
		if (count($parts) !== 2) {
			return null;
		}

		[$encoded, $signature] = $parts;
		$expected = $this->base64UrlEncode(data: hash_hmac('sha256', $encoded, $this->signingKey(), true));
		if (hash_equals($expected, $signature) === false) {
			return null;
		}

		return $encoded;
	}//end verifiedLinkBody()

	/**
	 * Resolve (or lazily mint) the per-instance HMAC signing key.
	 *
	 * @return string The signing key.
	 */
	private function signingKey(): string {
		$key = $this->appConfig->getValueString(AppIdentity::APP_ID, self::SIGNING_KEY_CONFIG, '');
		if ($key === '') {
			$key = $this->secureRandom->generate(64, ISecureRandom::CHAR_ALPHANUMERIC);
			$this->appConfig->setValueString(AppIdentity::APP_ID, self::SIGNING_KEY_CONFIG, $key, false, true);
		}

		return $key;
	}//end signingKey()

	/**
	 * Base64url-encode (RFC 4648 §5, no padding).
	 *
	 * @param string $data The raw data.
	 *
	 * @return string The encoded string.
	 */
	private function base64UrlEncode(string $data): string {
		return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
	}//end base64UrlEncode()
}//end class
