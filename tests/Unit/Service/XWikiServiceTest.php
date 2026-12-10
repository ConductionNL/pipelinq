<?php

/**
 * Unit tests for XWikiService.
 *
 * Covers XML parsing, HTML sanitisation, content extraction and the
 * unconfigured-fallback paths.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/xwiki-integration/tasks.md#10.1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\XwikiLinkServiceInterface;
use OCA\Pipelinq\Service\XWikiService;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for XWikiService.
 */
class XWikiServiceTest extends TestCase {
	/**
	 * The queries the xWiki leaf was asked.
	 *
	 * @var array<int, ListQuery>
	 */
	private array $askedQueries = [];

	/**
	 * Build a XWikiService with stub dependencies.
	 *
	 * By default the injected HTTP client THROWS on every request, which makes
	 * the OR-first search path return null (unavailable) and fall back to the
	 * legacy direct path — preserving the original test semantics. Pass a
	 * pre-wired $clientService to exercise the OR-first path explicitly.
	 *
	 * @param string $directUrl Direct URL override (empty disables fallback).
	 * @param IClientService|null $clientService Optional client-service override.
	 *
	 * @return XWikiService
	 */
	private function makeService(string $directUrl = '', ?IClientService $clientService = null, ?array $leafAnswer = null): XWikiService {
		if ($clientService === null) {
			$clientService = $this->createMock(originalClassName: IClientService::class);
			$throwingClient = $this->createMock(originalClassName: IClient::class);
			$throwingClient->method('get')->willThrowException(new \RuntimeException('no http in unit test'));
			$clientService->method('newClient')->willReturn($throwingClient);
		}

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$cacheFactory = $this->createMock(originalClassName: ICacheFactory::class);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);

		// OpenRegister's xWiki leaf, in process: no answer means the source is not usable.
		$xwikiLinks = $this->createMock(originalClassName: XwikiLinkServiceInterface::class);
		$xwikiLinks->method('searchPages')->willReturnCallback(
			function (ListQuery $query) use ($leafAnswer): array {
				$this->askedQueries[] = $query;
				if ($leafAnswer === null) {
					throw new \RuntimeException('xwiki source not usable');
				}

				return $leafAnswer;
			}
		);

		$cache = $this->createMock(originalClassName: ICache::class);
		// Empty cache: always miss → service must perform "fetch" path.
		$cache->method('get')->willReturn(null);
		$cacheFactory->method('createDistributed')->willReturn($cache);

		$appConfig->method('getValueString')
			->willReturnCallback(static function (string $app, string $key, string $default) use ($directUrl): string {
				if ($key === 'xwiki_direct_url') {
					return $directUrl;
				}
				if ($key === 'xwiki_cache_ttl') {
					return '300';
				}
				return $default;
			});

		// No OCA\Xwiki app registered in the container.
		$container->method('has')->willReturn(false);

		return new XWikiService(
			clientService: $clientService,
			appConfig: $appConfig,
			cacheFactory: $cacheFactory,
			container: $container,
			xwikiLinks: $xwikiLinks,
			logger: $logger
		);
	}//end makeService()

	/**
	 * Unconfigured fallback should return empty result envelope without
	 * attempting HTTP.
	 *
	 * @return void
	 */
	public function testSearchUnconfiguredReturnsEmpty(): void {
		$service = $this->makeService(directUrl: '');
		$result = $service->search(query: 'q', filter: ['limit' => 5]);

		$this->assertSame(expected: [], actual: $result['results']);
		$this->assertSame(expected: 0, actual: $result['total']);
		$this->assertSame(expected: 5, actual: $result['limit']);
		$this->assertSame(expected: 0, actual: $result['offset']);
	}//end testSearchUnconfiguredReturnsEmpty()

	/**
	 * Pages endpoint with empty space should return empty envelope.
	 *
	 * @return void
	 */
	public function testGetPagesEmptySpaceReturnsEmpty(): void {
		$service = $this->makeService(directUrl: 'http://xwiki.example/xwiki');
		$result = $service->getPages('', 10, 0);

		$this->assertSame(expected: [], actual: $result['results']);
		$this->assertSame(expected: 0, actual: $result['total']);
	}//end testGetPagesEmptySpaceReturnsEmpty()

	/**
	 * Status without a base URL reports unconfigured.
	 *
	 * @return void
	 */
	public function testStatusUnconfigured(): void {
		$service = $this->makeService(directUrl: '');
		$status = $service->getStatus();

		$this->assertFalse(condition: $status['available']);
		$this->assertSame(expected: '', actual: $status['baseUrl']);
		$this->assertSame(expected: 'unconfigured', actual: $status['source']);
	}//end testStatusUnconfigured()

	/**
	 * parseSearchResults reads xWiki XML.
	 *
	 * @return void
	 */
	public function testParseSearchResults(): void {
		$service = $this->makeService(directUrl: '');
		$xml = '<?xml version="1.0"?><results>'
				. '<searchResult><id>xwiki:Kennisbank.Paspoort</id><title>Paspoort</title>'
				. '<space>Kennisbank</space><modified>2026-03-20T10:30:00Z</modified>'
				. '<pageUrl>http://x/p</pageUrl></searchResult>'
				. '</results>';

		$parsed = $service->parseSearchResults($xml);

		$this->assertCount(expectedCount: 1, haystack: $parsed);
		$this->assertSame(expected: 'Paspoort', actual: $parsed[0]['title']);
		$this->assertSame(expected: 'Kennisbank', actual: $parsed[0]['space']);
		$this->assertSame(expected: 'xwiki:Kennisbank.Paspoort', actual: $parsed[0]['id']);
	}//end testParseSearchResults()

	/**
	 * parseSearchResults returns empty on empty input.
	 *
	 * @return void
	 */
	public function testParseSearchResultsEmpty(): void {
		$service = $this->makeService(directUrl: '');
		$this->assertSame(expected: [], actual: $service->parseSearchResults(''));
		$this->assertSame(expected: [], actual: $service->parseSearchResults('not xml'));
	}//end testParseSearchResultsEmpty()

	/**
	 * parsePageSummaries reads xWiki XML.
	 *
	 * @return void
	 */
	public function testParsePageSummaries(): void {
		$service = $this->makeService(directUrl: '');
		$xml = '<?xml version="1.0"?><pages>'
				. '<pageSummary><id>1</id><title>Paspoort</title><modified>2026-03-20T10:30:00Z</modified>'
				. '<xwikiAbsoluteUrl>http://x/p</xwikiAbsoluteUrl></pageSummary>'
				. '<pageSummary><id>2</id><title>Verhuizing</title><modified>2026-03-22T10:30:00Z</modified>'
				. '<xwikiAbsoluteUrl>http://x/v</xwikiAbsoluteUrl></pageSummary>'
				. '</pages>';

		$parsed = $service->parsePageSummaries($xml, 'Kennisbank');

		$this->assertCount(expectedCount: 2, haystack: $parsed);
		$this->assertSame(expected: 'Paspoort', actual: $parsed[0]['title']);
		$this->assertSame(expected: 'Kennisbank', actual: $parsed[0]['space']);
		$this->assertSame(expected: 'Verhuizing', actual: $parsed[1]['title']);
	}//end testParsePageSummaries()

	/**
	 * parsePage returns metadata from XML page.
	 *
	 * @return void
	 */
	public function testParsePage(): void {
		$service = $this->makeService(directUrl: '');
		$xml = '<?xml version="1.0"?><page>'
				. '<id>Kennisbank.Paspoort</id><title>Paspoort</title>'
				. '<modified>2026-03-20T10:30:00Z</modified><space>Kennisbank</space>'
				. '<xwikiAbsoluteUrl>http://x/p</xwikiAbsoluteUrl></page>';

		$parsed = $service->parsePage($xml);

		$this->assertSame(expected: 'Paspoort', actual: $parsed['title']);
		$this->assertSame(expected: 'Kennisbank', actual: $parsed['space']);
		$this->assertSame(expected: 'Kennisbank.Paspoort', actual: $parsed['id']);
	}//end testParsePage()

	/**
	 * sanitiseHtml strips script tags, on-handlers, and javascript: URLs.
	 *
	 * @return void
	 */
	public function testSanitiseHtmlStripsDangerousMarkup(): void {
		$service = $this->makeService(directUrl: '');
		$html = '<p>Hello</p><script>alert(1)</script><a href="javascript:alert(2)" onclick="alert(3)">click</a>';

		$clean = $service->sanitiseHtml($html);

		$this->assertStringNotContainsString(needle: '<script', haystack: $clean);
		$this->assertStringNotContainsString(needle: 'javascript:', haystack: $clean);
		$this->assertStringNotContainsString(needle: 'onclick=', haystack: $clean);
		$this->assertStringContainsString(needle: 'Hello', haystack: $clean);
	}//end testSanitiseHtmlStripsDangerousMarkup()

	/**
	 * sanitiseHtml strips style blocks and single-quoted event handlers.
	 *
	 * @return void
	 */
	public function testSanitiseHtmlStripsStyleAndSingleQuotedHandlers(): void {
		$service = $this->makeService(directUrl: '');
		$html = "<style>body{color:red}</style><img src='x' onerror='alert(1)'>";

		$clean = $service->sanitiseHtml($html);

		$this->assertStringNotContainsString(needle: '<style', haystack: $clean);
		$this->assertStringNotContainsString(needle: 'onerror=', haystack: $clean);
	}//end testSanitiseHtmlStripsStyleAndSingleQuotedHandlers()

	/**
	 * extractAndSanitiseHtml extracts the xwikicontent fragment when present.
	 *
	 * @return void
	 */
	public function testExtractAndSanitiseHtmlExtractsFragment(): void {
		$service = $this->makeService(directUrl: '');
		$html = '<html><body>'
				. '<div id="xwikicontent" class="xwiki-content"><p>Body</p><script>alert(1)</script></div>'
				. '<div id="xwikidocfooter">footer</div>'
				. '</body></html>';

		$extracted = $service->extractAndSanitiseHtml($html);

		$this->assertStringContainsString(needle: '<p>Body</p>', haystack: $extracted);
		$this->assertStringNotContainsString(needle: 'footer', haystack: $extracted);
		$this->assertStringNotContainsString(needle: '<script', haystack: $extracted);
	}//end testExtractAndSanitiseHtmlExtractsFragment()

	/**
	 * extractAndSanitiseHtml is a no-op on empty input.
	 *
	 * @return void
	 */
	public function testExtractAndSanitiseHtmlEmpty(): void {
		$service = $this->makeService(directUrl: '');
		$this->assertSame(expected: '', actual: $service->extractAndSanitiseHtml(''));
	}//end testExtractAndSanitiseHtmlEmpty()

	/**
	 * OR-first: a 200 from the OpenRegister xWiki search endpoint is mapped to
	 * the widget result shape and returned WITHOUT touching the legacy direct
	 * path (pipelinq-xwiki-through-or).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/pipelinq-xwiki-through-or/specs/xwiki-proxy/spec.md
	 */
	public function testSearchPrefersOpenRegisterOnSuccess(): void {
		$answer = [
			'results' => [
				['id' => 'Kennisbank.Paspoort', 'title' => 'Paspoort', 'space' => 'Kennisbank', 'url' => 'http://x/p', 'modified' => '2026-01-01'],
			],
			'total' => 1,
			'limit' => 5,
			'offset' => 0,
		];
		// Direct URL is empty → if the OR path were NOT taken, the result would
		// be the empty envelope. A non-empty result proves OR-first was used.
		$service = $this->makeService(directUrl: '', leafAnswer: $answer);
		$result = $service->search(query: 'paspoort', filter: ['limit' => 5]);

		$asked = $this->askedQueries[0];
		$this->assertSame(expected: ['paspoort', 5, 0], actual: [$asked->search, $asked->limit, $asked->offset]);

		$this->assertCount(expectedCount: 1, haystack: $result['results']);
		$this->assertSame(expected: 'Paspoort', actual: $result['results'][0]['title']);
		$this->assertSame(expected: 'Kennisbank', actual: $result['results'][0]['space']);
		$this->assertSame(expected: 'Kennisbank.Paspoort', actual: $result['results'][0]['id']);
		$this->assertSame(expected: [], actual: $result['results'][0]['tags']);
	}//end testSearchPrefersOpenRegisterOnSuccess()

	/**
	 * OR-first space filter: results from OR are still passed through the shared
	 * client-side space filter (finishSearch), proving both paths share filtering.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/pipelinq-xwiki-through-or/specs/xwiki-proxy/spec.md
	 */
	public function testSearchViaOpenRegisterAppliesSpaceFilter(): void {
		$answer = [
			'results' => [
				['id' => 'A.One', 'title' => 'One', 'space' => 'Kennisbank'],
				['id' => 'B.Two', 'title' => 'Two', 'space' => 'Other'],
			],
			'total' => 2,
			'limit' => 10,
			'offset' => 0,
		];
		$service = $this->makeService(directUrl: '', leafAnswer: $answer);
		$result = $service->search(query: 'q', filter: ['space' => 'Kennisbank']);

		$this->assertCount(expectedCount: 1, haystack: $result['results']);
		$this->assertSame(expected: 'Kennisbank', actual: $result['results'][0]['space']);
	}//end testSearchViaOpenRegisterAppliesSpaceFilter()

	/**
	 * Safe-partial fallback: when OR returns 503 (source dormant) the HTTP client
	 * throws, the OR path returns null, and search() falls back to the legacy
	 * direct path. With an empty direct URL that yields the empty envelope —
	 * proving a configured env with a real direct URL would keep working (no
	 * regression).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/pipelinq-xwiki-through-or/specs/xwiki-proxy/spec.md
	 */
	public function testSearchFallsBackToDirectPathWhenOrUnavailable(): void {
		// Default makeService injects a throwing client (simulates OR 503 / absent)
		// AND an empty direct URL → empty envelope via the legacy fallback path.
		$service = $this->makeService(directUrl: '');
		$result = $service->search(query: 'q', filter: ['limit' => 7]);

		$this->assertSame(expected: [], actual: $result['results']);
		$this->assertSame(expected: 0, actual: $result['total']);
		$this->assertSame(expected: 7, actual: $result['limit']);
	}//end testSearchFallsBackToDirectPathWhenOrUnavailable()

	/**
	 * A non-200 (e.g. 500) from OR also triggers the legacy fallback rather than
	 * surfacing a broken result.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/pipelinq-xwiki-through-or/specs/xwiki-proxy/spec.md
	 */
	public function testSearchFallsBackOnNon200(): void {
		$service = $this->makeService(directUrl: '', leafAnswer: ['unavailable' => true, 'cause' => 'upstream-service-down']);
		$result = $service->search(query: 'q', filter: ['limit' => 5]);

		// Direct URL empty → fallback yields empty envelope, no fatal.
		$this->assertSame(expected: [], actual: $result['results']);
		$this->assertSame(expected: 0, actual: $result['total']);
	}//end testSearchFallsBackOnNon200()

	/**
	 * Build the service with the xWiki app present in the container.
	 *
	 * @param \Closure $has   Answers the container's has() calls.
	 * @param \Closure $get   Answers the container's get() calls.
	 * @param ICache   $cache The cache the factory hands out.
	 * @param string   $ttl   The configured cache TTL.
	 * @param IClientService|null $clients The HTTP client service.
	 * @param LoggerInterface|null $logger The logger.
	 *
	 * @return XWikiService
	 */
	private function appService(
		\Closure $has,
		\Closure $get,
		ICache $cache,
		string $ttl = '300',
		?IClientService $clients = null,
		?LoggerInterface $logger = null
	): XWikiService {
		if (class_exists('OCA\Xwiki\SettingsManager') === false) {
			class_alias(get_class(new class {
			}), 'OCA\Xwiki\SettingsManager');
		}

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('has')->willReturnCallback($has);
		$container->method('get')->willReturnCallback($get);
		$cacheFactory = $this->createMock(originalClassName: ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($cache);
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($ttl): string {
				if ($key === 'xwiki_cache_ttl') {
					return $ttl;
				}

				return $default;
			}
		);

		return new XWikiService(
			clientService: ($clients ?? $this->createMock(originalClassName: IClientService::class)),
			appConfig: $appConfig,
			cacheFactory: $cacheFactory,
			container: $container,
			xwikiLinks: $this->createMock(originalClassName: XwikiLinkServiceInterface::class),
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class))
		);
	}//end appService()

	/**
	 * A manager double reporting a base URL.
	 *
	 * @param string $url The base URL.
	 *
	 * @return object
	 */
	private function manager(string $url): object {
		return new class ($url) {
			/**
			 * @param string $url The base URL.
			 */
			public function __construct(private string $url) {
			}

			/**
			 * @return string The base URL.
			 */
			public function getBaseUrl(): string {
				return $this->url;
			}
		};
	}//end manager()

	/**
	 * A cached page window is served from the cache without any fetch.
	 *
	 * @return void
	 */
	public function testGetPagesServesACachedWindow(): void {
		$payload = ['results' => [['id' => 'K.A']], 'total' => 1, 'limit' => 10, 'offset' => 0];
		$cache = $this->createMock(originalClassName: ICache::class);
		$cache->expects($this->once())->method('get')->willReturn(json_encode($payload));
		$cache->expects($this->never())->method('set');
		$clients = $this->createMock(originalClassName: IClientService::class);
		$clients->expects($this->never())->method('newClient');

		$service = $this->appService(
			has: static fn (): bool => true,
			get: fn (): object => $this->manager(url: 'http://wiki'),
			cache: $cache,
			clients: $clients
		);

		$this->assertSame(expected: $payload, actual: $service->getPages('Kennisbank', 10, 0));
	}//end testGetPagesServesACachedWindow()

	/**
	 * A non-positive configured TTL falls back to the default when caching.
	 *
	 * @return void
	 */
	public function testANonPositiveTtlCachesWithTheDefault(): void {
		$cache = $this->createMock(originalClassName: ICache::class);
		$cache->method('get')->willReturn(null);
		$cache->expects($this->once())->method('set')->with($this->isType('string'), $this->isType('string'), 300);
		$response = $this->createMock(originalClassName: IResponse::class);
		$response->method('getStatusCode')->willReturn(200);
		$response->method('getBody')->willReturn('<pages></pages>');
		$client = $this->createMock(originalClassName: IClient::class);
		$client->method('get')->willReturn($response);
		$clients = $this->createMock(originalClassName: IClientService::class);
		$clients->method('newClient')->willReturn($client);

		$service = $this->appService(
			has: static fn (): bool => true,
			get: fn (): object => $this->manager(url: 'http://wiki/'),
			cache: $cache,
			ttl: '0',
			clients: $clients
		);

		$result = $service->getPages('Kennisbank', 10, 0);
		$this->assertSame(expected: 0, actual: $result['total']);
	}//end testANonPositiveTtlCachesWithTheDefault()

	/**
	 * A failing SettingsManager lookup is logged and leaves xWiki unconfigured.
	 *
	 * @return void
	 */
	public function testAFailingSettingsManagerIsLoggedAsUnavailable(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('debug')
			->with('xWiki SettingsManager unavailable', $this->arrayHasKey('exception'));

		$service = $this->appService(
			has: static fn (): bool => true,
			get: static function (): object {
				throw new \RuntimeException('container broken');
			},
			cache: $this->createMock(originalClassName: ICache::class),
			logger: $logger
		);

		$this->assertSame(expected: 'unconfigured', actual: $service->getStatus()['source']);
	}//end testAFailingSettingsManagerIsLoggedAsUnavailable()

	/**
	 * The source reads direct-url when the app vanishes or the probe throws.
	 *
	 * @return void
	 */
	public function testStatusSourceFallsBackToDirectUrl(): void {
		foreach (['gone', 'throws'] as $mode) {
			$calls = 0;
			$service = $this->appService(
				has: static function () use (&$calls, $mode): bool {
					$calls++;
					if ($calls === 1) {
						return true;
					}

					if ($mode === 'throws') {
						throw new \RuntimeException('has failed');
					}

					return false;
				},
				get: fn (): object => $this->manager(url: 'http://wiki/'),
				cache: $this->createMock(originalClassName: ICache::class),
				clients: $this->createMock(originalClassName: IClientService::class)
			);

			$status = $service->getStatus();
			$this->assertSame(expected: 'direct-url', actual: $status['source'], message: $mode);
			$this->assertSame(expected: 'http://wiki', actual: $status['baseUrl'], message: $mode);
		}
	}//end testStatusSourceFallsBackToDirectUrl()

	/**
	 * Sanitising an empty fragment answers an empty string.
	 *
	 * @return void
	 */
	public function testSanitiseEmptyHtml(): void {
		$this->assertSame(expected: '', actual: $this->makeService()->sanitiseHtml(html: ''));
	}//end testSanitiseEmptyHtml()
}//end class
