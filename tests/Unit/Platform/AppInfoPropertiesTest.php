<?php

/**
 * The platform properties of pipelinq, asserted from its own files.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Platform
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/platform-properties/spec.md#REQ-PLAT-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Platform;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Licence, required apps, the absence of seat checks and the access posture of every route.
 *
 * Reads files only; executes no app code.
 */
#[CoversNothing]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesClass(\OCA\Pipelinq\Util\ResolvesRegister::class)]
class AppInfoPropertiesTest extends TestCase {

	/**
	 * Every route reachable without a Nextcloud session, with the check it relies on instead.
	 *
	 * A new public route fails the test until it is added here with its check (REQ-PLAT-005).
	 *
	 * @var array<string, string>
	 */
	private const PUBLIC_ROUTES = [
		'PublicSurveyController::showInvitation' => 'the per-invitation survey token',
		'PublicSurveyController::submitInvitation' => 'the per-invitation survey token',
		'CtiController::webhook' => 'the telephony platform\'s webhook signature, checked by CtiService::handleWebhook',
		'HealthController::index' => 'none: returns only the app\'s health status, no record data',
		'WebFormController::submitBySource' => 'the registered form key, rate-limited per anonymous caller (AnonRateLimit)',
		'WebFormController::submit' => 'the registered form key, rate-limited per anonymous caller (AnonRateLimit)',
		'WebChatWindowController::show' => 'an active web chat channel token; the frame-ancestors policy names only that channel\'s websites',
		'WebChatController::start' => 'an active web chat channel token, rate-limited per anonymous caller (AnonRateLimit)',
		'WebChatController::send' => 'the chat\'s visitor secret, checked against its stored hash; rate-limited per anonymous caller (AnonRateLimit)',
		'WebChatController::poll' => 'the chat\'s visitor secret, checked against its stored hash; rate-limited per anonymous caller (AnonRateLimit)',
		'PosPaymentController::webhook' => 'the payment terminal provider\'s webhook signature',
		'PortalTenantController::config' => 'the portal tenant (requireTenant); returns its public configuration only',
		'PortalAuthController::login' => 'the portal tenant and credentials, then the portal session token (requireTenant, requireSession)',
		'PortalAuthController::logout' => 'the portal tenant and credentials, then the portal session token (requireTenant, requireSession)',
		'PortalAuthController::extendSession' => 'the portal tenant and credentials, then the portal session token (requireTenant, requireSession)',
		'PortalAuthController::passwordResetRequest' => 'the portal tenant and credentials, then the portal session token (requireTenant, requireSession)',
		'PortalAuthController::passwordReset' => 'the portal tenant and credentials, then the portal session token (requireTenant, requireSession)',
		'PortalAuthController::mfaEnroll' => 'the portal tenant and credentials, then the portal session token (requireTenant, requireSession)',
		'PortalAuthController::mfaVerify' => 'the portal tenant and credentials, then the portal session token (requireTenant, requireSession)',
		'PortalAccountController::profile' => 'the portal session token (requireSession)',
		'PortalAccountController::updateProfile' => 'the portal session token (requireSession)',
		'PortalAccountController::verifyEmail' => 'the portal session token (requireSession)',
		'PortalAccountController::requestExport' => 'the portal session token (requireSession)',
		'PortalAccountController::requestClose' => 'the portal session token (requireSession)',
		'PortalAccountController::confirmClose' => 'the portal session token (requireSession)',
		'PortalAuditController::index' => 'the portal session token (requireSession)',
		'PortalDelegationController::index' => 'the portal session token (requireSession)',
		'PortalDelegationController::create' => 'the portal session token (requireSession)',
		'PortalDelegationController::destroy' => 'the portal session token (requireSession)',
		'PortalDocumentController::sign' => 'the portal session token and the document token (requireSession, validateToken)',
		'PortalDocumentController::download' => 'the portal session token and the document token (requireSession, validateToken)',
		'PortalRequestController::index' => 'the portal session token (requireSession)',
		'PortalRequestController::create' => 'the portal session token (requireSession)',
		'PortalRequestController::categories' => 'the portal session token (requireSession)',
		'PortalRequestController::show' => 'the portal session token (requireSession)',
		'PortalRequestController::reply' => 'the portal session token (requireSession)',
		'PortalRequestAttachmentController::attach' => 'the portal session token (requireSession); PortalRequestAttachments only stores on a request the account may see',
		'PortalDataController::invoices' => 'the portal session token and per-object access (requireSession, requireObjectAccess)',
		'PortalDataController::invoice' => 'the portal session token and per-object access (requireSession, requireObjectAccess)',
		'PortalDataController::contracts' => 'the portal session token and per-object access (requireSession, requireObjectAccess)',
		'PortalDataController::contract' => 'the portal session token and per-object access (requireSession, requireObjectAccess)',
		'PortalDataController::orders' => 'the portal session token and per-object access (requireSession, requireObjectAccess)',
		'PortalDataController::order' => 'the portal session token and per-object access (requireSession, requireObjectAccess)',
		'PortalController::services' => 'the signed booking link (validateSignedLink, HMAC)',
		'PortalController::availability' => 'the signed booking link (validateSignedLink, HMAC)',
		'PortalController::book' => 'the signed booking link (validateSignedLink, HMAC)',
		'PortalController::reschedule' => 'the signed booking link (validateSignedLink, HMAC)',
		'PortalController::cancel' => 'the signed booking link (validateSignedLink, HMAC)',
		'PortalController::getBooking' => 'the signed booking link (validateSignedLink, HMAC)',
		'PortalPageController::index' => 'none: serves the portal\'s page shell, which holds no record data',
		'PortalPageController::subpath' => 'none: serves the portal\'s page shell, which holds no record data',
		'BlastWebhookController::sendgrid' => 'the mail provider\'s webhook signature (verifySignature)',
		'BlastWebhookController::ses' => 'the mail provider\'s webhook signature (verifySignature)',
		'BlastWebhookController::twilio' => 'the mail provider\'s webhook signature (verifySignature)',
		'BookingLinkAppointmentPageController::change' => 'the link token plus the booking\'s random reference (BookingLinkLog::find, throttled)',
		'BookingLinkAppointmentPageController::show' => 'the link token plus the booking\'s random reference (BookingLinkLog::find, throttled)',
		'BookingLinkPageController::book' => 'the owner\'s booking link token (BookingLinkTokens::ownerOf, brute-force throttled)',
		'BookingLinkPageController::show' => 'the owner\'s booking link token (BookingLinkTokens::ownerOf, brute-force throttled)',
		'BlastWebhookController::brevo' => 'the mail provider\'s webhook signature (verifySignature)',
		'BlastWebhookController::mailjet' => 'the mail provider\'s webhook signature (verifySignature)',
		'BlastWebhookController::mailgun' => 'the mail provider\'s webhook signature (verifySignature)',
		'BlastWebhookController::postmark' => 'the mail provider\'s webhook signature (verifySignature)',
		'BlastTrackingController::open' => 'the per-recipient tracking token (verifyToken, hash_equals)',
		'BlastTrackingController::click' => 'the per-recipient tracking token (verifyToken, hash_equals)',
		'ListPublicController::confirm' => 'the subscriber\'s list token',
		'ListPublicController::unsubscribePage' => 'the subscriber\'s list token',
		'ListPublicController::unsubscribe' => 'the subscriber\'s list token',
		'ListPublicController::preferences' => 'the subscriber\'s list token',
		'ListPublicController::savePreferences' => 'the subscriber\'s list token',
		'ListPublicController::subscribe' => 'the subscriber\'s list token',
		'PublicBookingLinkController::slots' => 'the owner\'s booking link token (BookingLinkTokens::ownerOf, brute-force throttled)',
		'PublicBookingLinkController::book' => 'the owner\'s booking link token (BookingLinkTokens::ownerOf, brute-force throttled)',
		'AppointmentPaymentWebhookController::callback' => 'the payment provider\'s HMAC signature (verifySignature, hash_equals)',
		'ZgwNotificationController::inbox' => 'the ZGW notification token (hash_equals)',
		'MessagingWebhookController::whatsapp' => 'the SMS / WhatsApp provider\'s webhook signature',
		'MessagingWebhookController::sms' => 'the SMS / WhatsApp provider\'s webhook signature',
		'PortalQuestionController::ask' => 'the portal assertion header (PortalAssertionVerifier)',
		'PortalQuestionController::reply' => 'the portal assertion header (PortalAssertionVerifier)',
		'PortalQuoteController::accept' => 'the portal assertion header (PortalAssertionVerifier)',
		'PortalContractController::refuse' => 'the portal assertion header (PortalAssertionVerifier)',
		'PortalContractController::sign' => 'the portal assertion header (PortalAssertionVerifier)',
		'PortalQuoteSigningController::decline' => 'the portal assertion header (PortalAssertionVerifier)',
		'PortalQuoteSigningController::document' => 'the portal assertion header (PortalAssertionVerifier)',
		'PortalQuoteSigningController::sign' => 'the portal assertion header (PortalAssertionVerifier)',
		'PortalOwnTicketController::resolve' => 'the portal assertion header (PortalAssertionVerifier)',
		'PortalOwnTicketController::approve' => 'the portal assertion header (PortalAssertionVerifier)',
		'PortalMessageController::reply' => 'the portal assertion header (PortalAssertionVerifier)',
		'PortalMessageController::replyToRequest' => 'the portal assertion header (PortalAssertionVerifier)',
		'PortalMessageController::send' => 'the portal assertion header (PortalAssertionVerifier)',
		'BerichtenboxWebhookController::readReceipt' => 'the Berichtenbox webhook signature (signedPayload)',
		'BerichtenboxWebhookController::inboundReply' => 'the Berichtenbox webhook signature (signedPayload)',
		'BrpController::mutationWebhook' => 'the BRP mutation feed\'s X-Signature header',
		'EventCancelController::show' => 'the signed per-registration cancel token (EventEmailService)',
		'EventCancelController::cancel' => 'the signed per-registration cancel token (EventEmailService)',
		'OpenApiController::show' => 'none: serves the static OpenAPI document, no record data',
		'MailAddInPageController::manifest' => 'none: serves the Outlook add-in manifest, which holds only this instance\'s public URLs',
		'MailAddInPageController::taskpane' => 'none: serves the Outlook pane\'s page shell; its calls carry an app password (MailAddInCallerGate::caller)',
	];

	/**
	 * Routes that declare no access attribute and so take the Nextcloud default: admins only.
	 *
	 * Pinned, so a new route without an attribute fails the test (REQ-PLAT-005).
	 *
	 * @var array<int, string>
	 */
	private const ADMIN_DEFAULT_ROUTES = [
		'notes#deleteAll',
		'cti#updateConfig',
		'cti#testConnection',
		'cti#eventLog',
		'callback#reassign',
		'posRole#create',
		'posRole#update',
		'posRole#destroy',
		'posStaff#index',
		'posStaff#create',
		'posStaff#show',
		'posStaff#update',
		'posStaff#destroy',
		'posPayment#index',
		'posPayment#show',
		'posPayment#update',
		'posPayment#test',
		'messagingAdmin#getServiceAccount',
		'messagingAdmin#saveServiceAccount',
		'mailIntakeAdmin#accounts',
		'mailIntakeAdmin#saveAccounts',
		'backgroundServiceAccount#show',
		'backgroundServiceAccount#save',
		'berichtenboxAdmin#retry',
		'berichtenboxAdmin#stats',
		'portalAdmin#getConfig',
		'portalAdmin#saveConfig',
		'portalAdmin#accounts',
		'portalAdmin#tenants',
		'portalAdmin#auditEvents',
		'portalAdmin#getServiceAccount',
		'portalAdmin#saveServiceAccount',
	];

	/**
	 * The words a seat or licence-key check would use (REQ-PLAT-003).
	 *
	 * @var string
	 */
	private const SEAT_CHECK = '/\b(maxUsers|seatCount|licenseKey|licenceKey)\b/i';

	/**
	 * A Nextcloud access attribute or annotation.
	 *
	 * @var string
	 */
	private const ACCESS = '/#\[(?:\\\\?OCP\\\\AppFramework\\\\Http\\\\Attribute\\\\)?(PublicPage|NoAdminRequired|AuthorizedAdminSetting)\b|@(PublicPage|NoAdminRequired|AuthorizedAdminSetting)\b/';

	/**
	 * The public-page marker alone.
	 *
	 * @var string
	 */
	private const PUBLIC_PAGE = '/#\[(?:\\\\?OCP\\\\AppFramework\\\\Http\\\\Attribute\\\\)?PublicPage\b|@PublicPage\b/';

	/**
	 * A file of the app, by path from the app root.
	 *
	 * @param string $path The relative path.
	 *
	 * @return string The contents.
	 */
	private function file(string $path): string {
		return (string)file_get_contents(dirname(__DIR__, 3) . '/' . $path);
	}//end file()

	/**
	 * info.xml and LICENSE both name the EUPL-1.2 (REQ-PLAT-002).
	 *
	 * @return void
	 */
	public function testTheLicenceIsTheEuplInBothPlaces(): void {
		$info = simplexml_load_string($this->file(path: 'appinfo/info.xml'));

		$this->assertSame(expected: 'EUPL-1.2', actual: (string)$info->licence);
		$this->assertStringStartsWith(prefix: 'EUROPEAN UNION PUBLIC LICENCE v. 1.2', string: $this->file(path: 'LICENSE'));
	}//end testTheLicenceIsTheEuplInBothPlaces()

	/**
	 * OpenRegister is the only app the manifest requires; every other one is optional (REQ-PLAT-001).
	 *
	 * @return void
	 */
	public function testOpenRegisterIsTheOnlyRequiredApp(): void {
		$manifest = json_decode($this->file(path: 'src/manifest.json'), true);

		$required = [];
		foreach ($manifest['dependencies'] as $dependency) {
			if (is_string($dependency) === true) {
				$required[] = $dependency;
				continue;
			}

			if (($dependency['required'] ?? true) !== false) {
				$required[] = $dependency['id'];
			}
		}

		$this->assertSame(expected: ['openregister'], actual: $required);
	}//end testOpenRegisterIsTheOnlyRequiredApp()

	/**
	 * No file under lib/ counts seats or checks a licence key (REQ-PLAT-003).
	 *
	 * @return void
	 */
	public function testNothingInLibCountsSeats(): void {
		$found = [];
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 3) . '/lib'));
		foreach ($files as $file) {
			if ($file->isFile() === true && preg_match(self::SEAT_CHECK, (string)file_get_contents($file->getPathname()), $match) === 1) {
				$found[] = $file->getFilename() . ': ' . $match[0];
			}
		}

		$this->assertSame(expected: [], actual: $found);
	}//end testNothingInLibCountsSeats()

	/**
	 * Every routed method declares its access posture; public ones are the listed ones (REQ-PLAT-005).
	 *
	 * @return void
	 */
	public function testEveryRouteDeclaresItsAccessPosture(): void {
		$undeclared = [];
		$public = [];
		foreach ($this->routedMethods() as $route => [$class, $method]) {
			[$head, $classHead] = $this->declarationOf(class: $class, method: $method);
			$declared = $head . $classHead;
			if (preg_match(self::ACCESS, $declared) !== 1) {
				$undeclared[] = $route;
			}

			if (preg_match(self::PUBLIC_PAGE, $declared) === 1) {
				$public[] = $class . '::' . $method;
			}
		}

		$this->assertSame(expected: self::ADMIN_DEFAULT_ROUTES, actual: $undeclared, message: 'a route without an access attribute');
		$listed = array_keys(self::PUBLIC_ROUTES);
		sort($listed);
		$public = array_values(array_unique($public));
		sort($public);
		$this->assertSame(expected: $listed, actual: $public, message: 'a public route not listed with its check, or a listed one no longer public');
	}//end testEveryRouteDeclaresItsAccessPosture()

	/**
	 * Every public route names a check, or says why it needs none.
	 *
	 * @return void
	 */
	public function testEveryPublicRouteNamesItsCheck(): void {
		foreach (self::PUBLIC_ROUTES as $route => $check) {
			$this->assertNotSame(expected: '', actual: trim($check), message: $route);
		}
	}//end testEveryPublicRouteNamesItsCheck()

	/**
	 * The routed controller methods, by route name, in routes.php order.
	 *
	 * @return array<string, array{0: string, 1: string}> Route name => [controller class, method].
	 */
	private function routedMethods(): array {
		$routes = require dirname(__DIR__, 3) . '/appinfo/routes.php';
		$methods = [];
		foreach ($routes as $list) {
			foreach ($list as $route) {
				[$controller, $method] = explode('#', $route['name']);
				$class = ucfirst(str_replace(' ', '', ucwords(str_replace(['_', '-'], ' ', $controller)))) . 'Controller';
				$methods[$route['name']] = [$class, $method];
			}
		}

		return $methods;
	}//end routedMethods()

	/**
	 * The docblock and attributes in front of a method, and those in front of its class.
	 *
	 * @param string $class  The controller class name.
	 * @param string $method The method name.
	 *
	 * @return array{0: string, 1: string} The method's head and the class's head.
	 */
	private function declarationOf(string $class, string $method): array {
		$path = 'lib/Controller/' . $class . '.php';
		$this->assertFileExists(filename: dirname(__DIR__, 3) . '/' . $path, message: 'routed controller ' . $class);
		$source = $this->file(path: $path);

		$found = preg_match(
			'/((?:\/\*\*(?:(?!\*\/).)*\*\/\s*)?(?:#\[[^\n]*\]\s*)*)public function ' . preg_quote($method, '/') . '\s*\(/s',
			$source,
			$head
		);
		$this->assertSame(expected: 1, actual: $found, message: 'routed method ' . $class . '::' . $method);

		$classHead = '';
		if (preg_match('/((?:#\[[^\n]*\]\s*)*)(?:final |abstract )?class /', $source, $match) === 1) {
			$classHead = $match[1];
		}

		return [$head[1], $classHead];
	}//end declarationOf()
}//end class
