<?php

/**
 * Unit tests for PhoneNormaliser.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/cti-screenpop-adapter/tasks.md#task-8.1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\PhoneNormaliser;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for PhoneNormaliser.
 */
class PhoneNormaliserTest extends TestCase {
	/**
	 * Mock app config.
	 *
	 * @var IAppConfig
	 */
	private IAppConfig $appConfig;

	/**
	 * Mock logger.
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface $logger;

	/**
	 * The normaliser under test.
	 *
	 * @var PhoneNormaliser
	 */
	private PhoneNormaliser $normaliser;

	/**
	 * Set up the test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->appConfig->method('getValueString')->willReturn('NL');

		$this->normaliser = new PhoneNormaliser($this->appConfig,
			$this->logger,
		);
	}//end setUp()

	/**
	 * Test E.164 input passes through unchanged (digits only).
	 *
	 * @return void
	 */
	public function testE164PassesThrough(): void {
		$result = $this->normaliser->normaliseForOrg('+31612345678');
		$this->assertSame('+31612345678', $result['e164']);
		$this->assertSame('+31612345678', $result['raw']);
	}//end testE164PassesThrough()

	/**
	 * Test Dutch national format gets a +31 prefix.
	 *
	 * @return void
	 */
	public function testNationalLeadingZeroBecomesE164(): void {
		$result = $this->normaliser->normaliseForOrg('06 12345678');
		$this->assertSame('+31612345678', $result['e164']);
	}//end testNationalLeadingZeroBecomesE164()

	/**
	 * Test 00 prefix becomes a + sign.
	 *
	 * @return void
	 */
	public function testDoubleZeroBecomesE164(): void {
		$result = $this->normaliser->normaliseForOrg('0031612345678');
		$this->assertSame('+31612345678', $result['e164']);
	}//end testDoubleZeroBecomesE164()

	/**
	 * A national number with spaces gets the default country's code and the raw input is kept.
	 *
	 * @return void
	 */
	public function testNationalNumberWithSpacesKeepsTheRawInput(): void {
		$result = $this->normaliser->normaliseForOrg('06 1234 5678');
		$this->assertSame(['e164' => '+31612345678', 'raw' => '06 1234 5678'], $result);
	}//end testNationalNumberWithSpacesKeepsTheRawInput()

	/**
	 * A number with another country's code keeps that code, not the org's default.
	 *
	 * @return void
	 */
	public function testInternationalNumberKeepsItsOwnCountryCode(): void {
		$result = $this->normaliser->normaliseForOrg('+33 1 42 68 53 00');
		$this->assertSame(['e164' => '+33142685300', 'raw' => '+33 1 42 68 53 00'], $result);
	}//end testInternationalNumberKeepsItsOwnCountryCode()

	/**
	 * Test an unparseable input returns null e164.
	 *
	 * @return void
	 */
	public function testGarbageReturnsNull(): void {
		$result = $this->normaliser->normaliseForOrg('???');
		$this->assertNull($result['e164']);
		$this->assertSame('???', $result['raw']);
	}//end testGarbageReturnsNull()

	/**
	 * Test empty string returns null.
	 *
	 * @return void
	 */
	public function testEmptyStringReturnsNull(): void {
		$result = $this->normaliser->normaliseForOrg('');
		$this->assertNull($result['e164']);
	}//end testEmptyStringReturnsNull()

	/**
	 * A provider callback names the sender internationally, often without the
	 * '+': Meta and MessageBird send 31611119999. That is +31611119999, not a
	 * national number to prefix with the country code again.
	 *
	 * @return void
	 */
	public function testInboundSenderWithoutPlusIsInternational(): void {
		$this->assertSame('+31611119999', $this->normaliser->normaliseInbound('31611119999'));
	}//end testInboundSenderWithoutPlusIsInternational()

	/**
	 * An inbound sender already in E.164, in 00-form or national form ends up
	 * in the same E.164 string, so an opt-out on the number matches every
	 * later send to it.
	 *
	 * @return void
	 */
	public function testInboundSenderFormsMeetInOneE164(): void {
		$this->assertSame('+31611119999', $this->normaliser->normaliseInbound('+31 6 1111 9999'));
		$this->assertSame('+31611119999', $this->normaliser->normaliseInbound('0031611119999'));
		$this->assertSame('+31611119999', $this->normaliser->normaliseInbound('0611119999'));
	}//end testInboundSenderFormsMeetInOneE164()

	/**
	 * A sender that is not a phone number is kept as it came, trimmed, rather
	 * than dropped: the caller still has an address to record.
	 *
	 * @return void
	 */
	public function testInboundSenderThatIsNoNumberIsKept(): void {
		$this->assertSame('???', $this->normaliser->normaliseInbound(' ??? '));
		$this->assertSame('', $this->normaliser->normaliseInbound(''));
	}//end testInboundSenderThatIsNoNumberIsKept()
	/**
	 * Every number shape, per configured country: a plus keeps the digits
	 * (also a plus followed by a zero); 00 drops the 00; a leading zero takes
	 * the country code; bare digits get it prepended; an unknown or blank
	 * country is the Netherlands; a candidate outside 8 to 15 digits is none;
	 * the raw input always comes back as given.
	 *
	 * @return void
	 */
	public function testEveryNumberShape(): void {
		$cases = [
			['NL', ' +31 6 1234 5678 ', '+31612345678'],
			['NL', '+0612345678', '+0612345678'],
			['BE', '0032 470 12 34 56', '+32470123456'],
			['BE', '0470 12 34 56', '+32470123456'],
			['de', '30 1234567', '+49301234567'],
			['XX', '0612345678', '+31612345678'],
			[' ', '0612345678', '+31612345678'],
			['US', '0123', null],
			['NL', '+3161234567890123', null],
		];
		foreach ($cases as [$country, $raw, $e164]) {
			$appConfig = $this->createMock(IAppConfig::class);
			$appConfig->method('getValueString')->willReturn($country);
			$result = (new PhoneNormaliser($appConfig, $this->createMock(LoggerInterface::class)))->normaliseForOrg($raw);
			$this->assertSame(['e164' => $e164, 'raw' => $raw], $result, $raw);
		}
	}//end testEveryNumberShape()
}//end class
