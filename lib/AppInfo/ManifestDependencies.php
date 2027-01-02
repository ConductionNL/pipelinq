<?php

/**
 * Pipelinq ManifestDependencies
 *
 * The dependency app ids declared in src/manifest.json, cached locally.
 *
 * @category AppInfo
 * @package  OCA\Pipelinq\AppInfo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\AppInfo;

use OCP\ICache;
use Throwable;

/**
 * The `dependencies` of the app manifest, read on every page render.
 *
 * The manifest is the whole SPA configuration (374 KB): decoding it to read one
 * short list cost ~2.4 ms of every Nextcloud page with pipelinq enabled. The ids
 * are kept in the local memory cache under the file's path, modification time
 * and size, so a deployed manifest is read again at once.
 *
 * @spec openspec/changes/archive/2026-11-29-manifest-dependencies-read-once/tasks.md#task-1
 */
final class ManifestDependencies {

	/**
	 * How long the ids are kept, in seconds; a changed file is a new key anyway.
	 *
	 * @var int
	 */
	public const TTL = 3600;

	/**
	 * Constructor.
	 *
	 * @param string      $path  The manifest file.
	 * @param ICache|null $cache The local memory cache, null for none.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly string $path,
		private readonly ?ICache $cache,
	) {
	}//end __construct()

	/**
	 * The dependency app ids, empty when the manifest is absent or malformed.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/archive/2026-11-29-manifest-dependencies-read-once/tasks.md#task-1
	 */
	public function ids(): array {
		if (is_file($this->path) === false) {
			return [];
		}

		$key    = $this->key();
		$cached = null;
		if ($key !== null) {
			$cached = $this->cachedIds(key: $key);
		}

		if ($cached !== null) {
			return $cached;
		}

		$ids = self::parse(json: (string)file_get_contents($this->path));
		$this->remember(key: $key, ids: $ids);

		return $ids;
	}//end ids()

	/**
	 * Keep the ids in the cache; a cache that cannot be written only costs a decode next time.
	 *
	 * @param string|null       $key The cache key, null without a cache.
	 * @param array<int,string> $ids The ids.
	 *
	 * @return void
	 */
	private function remember(?string $key, array $ids): void {
		if ($key === null) {
			return;
		}

		try {
			$this->cache?->set($key, $ids, self::TTL);
		} catch (Throwable) {
			return;
		}
	}//end remember()

	/**
	 * The dependency ids in a manifest's JSON: string entries or entries with an `id`.
	 *
	 * An entry without a usable id drops out rather than reaching `implode()` /
	 * an array key, both of which would take the whole page down from inside `boot()`.
	 *
	 * @param string $json The manifest JSON.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/archive/2026-11-29-manifest-dependencies-read-once/tasks.md#task-1
	 */
	public static function parse(string $json): array {
		$manifest = json_decode($json, associative: true);
		$entries  = [];
		if (is_array($manifest) === true) {
			$entries = ($manifest['dependencies'] ?? null);
		}

		if (is_array($entries) === false) {
			return [];
		}

		$ids = array_map(static fn (mixed $entry): string => self::idOf(entry: $entry), $entries);

		return array_values(array_filter($ids, static fn (string $id): bool => $id !== ''));
	}//end parse()

	/**
	 * The id of one dependency entry, '' when it has no usable one.
	 *
	 * @param mixed $entry A string or an entry with an `id`.
	 *
	 * @return string
	 */
	private static function idOf(mixed $entry): string {
		if (is_array($entry) === true) {
			$entry = ($entry['id'] ?? null);
		}

		if (is_string($entry) === true) {
			return $entry;
		}

		return '';
	}//end idOf()

	/**
	 * The ids the cache holds under a key, or null when it holds none.
	 *
	 * @param string $key The key.
	 *
	 * @return array<int, string>|null
	 */
	private function cachedIds(string $key): ?array {
		try {
			$cached = $this->cache?->get($key);
		} catch (Throwable) {
			return null;
		}

		if (is_array($cached) === false) {
			return null;
		}

		return array_values(array_filter($cached, static fn (mixed $id): bool => is_string($id) === true && $id !== ''));
	}//end cachedIds()

	/**
	 * The cache key: the file's path, modification time and size; null without a cache.
	 *
	 * @return string|null
	 */
	private function key(): ?string {
		if ($this->cache === null) {
			return null;
		}

		clearstatcache(true, $this->path);
		$mtime = filemtime($this->path);
		$size  = filesize($this->path);
		if ($mtime === false || $size === false) {
			return null;
		}

		// NOSEMGREP: php.lang.security.weak-crypto.weak-crypto -- The hash only shortens the path in a cache key.
		return 'manifest_deps:'.md5($this->path).':'.$mtime.':'.$size;
	}//end key()
}//end class
