<?php

/**
 * Pipelinq SegmentSettings
 *
 * @category  Service
 * @package   OCA\Pipelinq\Service\Marketing
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/marketing-segmentation/spec.md#requirement-segments-are-live-not-frozen-lists
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Marketing;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The app-config slugs a Segment is read and written under, and the cache
 * that holds each segment's size estimate for the configured TTL. Log
 * messages keep the `SegmentService.` prefix: they are SegmentService's own.
 *
 * @spec openspec/specs/marketing-segmentation/spec.md#requirement-segments-are-live-not-frozen-lists
 */
class SegmentSettings {

	/**
	 * Estimate cache TTL in seconds when `segment.estimate_ttl_seconds` is unset.
	 */
	private const DEFAULT_ESTIMATE_TTL_SECONDS = 3600;

	/**
	 * Segment schema slug when `segment_schema` is unset.
	 */
	private const DEFAULT_SEGMENT_SCHEMA_SLUG = 'segment';

	/**
	 * Register slug when `register` is unset; Pipelinq's register is `pipelinq`.
	 */
	private const DEFAULT_REGISTER_SLUG = 'pipelinq';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig      $appConfig    Pipelinq app config.
	 * @param ICacheFactory   $cacheFactory NC cache factory.
	 * @param LoggerInterface $logger       Logger.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private ICacheFactory $cacheFactory,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The register slug from app config.
	 *
	 * @return string Register slug.
	 *
	 * @spec openspec/specs/marketing-segmentation/spec.md#requirement-segments-are-live-not-frozen-lists
	 */
	public function registerSlug(): string {
		return ($this->configuredSlug(keys: ['register']) ?? self::DEFAULT_REGISTER_SLUG);
	}//end registerSlug()

	/**
	 * The Segment schema slug from app config.
	 *
	 * @return string Schema slug.
	 *
	 * @spec openspec/specs/marketing-segmentation/spec.md#requirement-segments-are-live-not-frozen-lists
	 */
	public function segmentSchemaSlug(): string {
		return ($this->configuredSlug(keys: ['segment_schema']) ?? self::DEFAULT_SEGMENT_SCHEMA_SLUG);
	}//end segmentSchemaSlug()

	/**
	 * The first slug set under one of the app-config keys.
	 *
	 * @param array<int, string> $keys The app-config keys, in order.
	 *
	 * @return string|null The slug, or null when none is set.
	 *
	 * @spec openspec/specs/marketing-segmentation/spec.md#requirement-segments-are-live-not-frozen-lists
	 */
	public function configuredSlug(array $keys): ?string {
		foreach ($keys as $key) {
			$slug = $this->appConfig->getValueString(AppIdentity::APP_ID, $key, '');
			if ($slug !== '') {
				return $slug;
			}
		}

		return null;
	}//end configuredSlug()

	/**
	 * The cached size estimate of a segment; null on a miss or without a cache.
	 *
	 * @param string $segmentId Segment UUID or slug.
	 *
	 * @return int|null The cached count.
	 *
	 * @spec openspec/specs/marketing-segmentation/spec.md#requirement-segments-are-live-not-frozen-lists
	 */
	public function cachedEstimate(string $segmentId): ?int {
		$cached = $this->estimateCache()?->get('estimate:' . $segmentId);
		if (is_int($cached) === true) {
			return $cached;
		}

		if (is_numeric($cached) === true) {
			return (int)$cached;
		}

		return null;
	}//end cachedEstimate()

	/**
	 * Cache a segment's size estimate for the configured TTL.
	 *
	 * @param string $segmentId Segment UUID or slug.
	 * @param int    $count     The counted size.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/marketing-segmentation/spec.md#requirement-segments-are-live-not-frozen-lists
	 */
	public function cacheEstimate(string $segmentId, int $count): void {
		$this->estimateCache()?->set('estimate:' . $segmentId, $count, $this->estimateTtl());
	}//end cacheEstimate()

	/**
	 * The estimate TTL from app config, 3600s when unset or invalid.
	 *
	 * @return int TTL seconds.
	 */
	private function estimateTtl(): int {
		$configured = $this->appConfig->getValueString(
			AppIdentity::APP_ID,
			'segment.estimate_ttl_seconds',
			(string)self::DEFAULT_ESTIMATE_TTL_SECONDS
		);
		if ($configured === '' || is_numeric($configured) === false || (int)$configured < 0) {
			return self::DEFAULT_ESTIMATE_TTL_SECONDS;
		}

		return (int)$configured;
	}//end estimateTtl()

	/**
	 * The distributed estimate cache, falling back to the local one.
	 *
	 * @return ICache|null The cache, or null when neither can be made.
	 */
	private function estimateCache(): ?ICache {
		try {
			if ($this->cacheFactory->isAvailable() === true) {
				return $this->cacheFactory->createDistributed('pipelinq_segment_estimate');
			}
		} catch (Throwable $e) {
			$this->logger->info(
				'SegmentService.getEstimateCache: distributed cache unavailable',
				['exception' => $e->getMessage()]
			);
		}

		try {
			return $this->cacheFactory->createLocal('pipelinq_segment_estimate');
		} catch (Throwable $e) {
			$this->logger->warning(
				'SegmentService.getEstimateCache: local cache unavailable',
				['exception' => $e->getMessage()]
			);
			return null;
		}
	}//end estimateCache()
}//end class
