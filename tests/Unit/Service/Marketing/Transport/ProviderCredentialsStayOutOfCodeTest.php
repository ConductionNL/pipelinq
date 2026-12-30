<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Marketing\Transport;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * A provider-kind send goes through the connector app's call service against
 * the resolved source, so pipelinq code imports no provider SDK, reads no key
 * and opens no HTTP connection of its own.
 *
 * @spec openspec/specs/marketing-blast/spec.md#scenario-pipelinq-code-never-touches-provider-credentials
 */
class ProviderCredentialsStayOutOfCodeTest extends TestCase {

	/**
	 * Every PHP file under a directory of the app.
	 *
	 * @param string $directory The directory below the app root.
	 *
	 * @return array<string, string> File path to its contents.
	 */
	private function sources(string $directory): array {
		$found = [];
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 5).'/'.$directory, RecursiveDirectoryIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() === 'php') {
				$found[$file->getPathname()] = (string)file_get_contents($file->getPathname());
			}
		}

		return $found;
	}//end sources()

	/**
	 * No file imports a provider SDK or names a provider's API host.
	 *
	 * @return void
	 */
	public function testNoCodeImportsAProviderSdkOrNamesAProviderHost(): void {
		$this->assertNotSame(expected: [], actual: $this->sources(directory: 'lib/Service/Marketing'));
		foreach ($this->sources(directory: 'lib') as $path => $code) {
			$this->assertSame(expected: 0, actual: preg_match('/^use (SendGrid|Mailgun|Postmark|Mailjet|Brevo|Aws|SendinBlue)\\\\/mi', $code), message: $path.' imports a provider SDK');
			$this->assertSame(
				expected: 0,
				actual: preg_match('#api\.sendgrid|api\.mailgun|postmarkapp\.com|api\.brevo|api\.mailjet|amazonaws\.com#i', $code),
				message: $path.' names a provider API host'
			);
		}
	}//end testNoCodeImportsAProviderSdkOrNamesAProviderHost()

	/**
	 * The transports read no credential and open no connection of their own.
	 *
	 * @return void
	 */
	public function testTheTransportsReadNoKeyAndOpenNoConnection(): void {
		$sources = $this->sources(directory: 'lib/Service/Marketing/Transport');
		$this->assertNotSame(expected: [], actual: $sources);
		foreach ($sources as $path => $code) {
			$code = (string)preg_replace('#/\*.*?\*/|//[^\n]*#s', '', $code);
			$this->assertSame(expected: 0, actual: preg_match('/Authorization|IClientService|curl_init|api_?key|Bearer /i', $code), message: $path.' handles a credential or connects itself');
		}
	}//end testTheTransportsReadNoKeyAndOpenNoConnection()
}//end class
