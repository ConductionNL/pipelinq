<?php

/**
 * Unit tests for the Azure Data Lake, BigQuery and Google Cloud Storage export adapters.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Adapter
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Adapter;

use OCA\Pipelinq\Adapter\AbstractOpenConnectorSink;
use OCA\Pipelinq\Adapter\AzureDataLakeExportAdapter;
use OCA\Pipelinq\Adapter\BigQueryExportAdapter;
use OCA\Pipelinq\Adapter\GcsExportAdapter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * The destination type each cloud adapter answers to and what it reports as the acknowledgement.
 */
class CloudExportAdaptersTest extends TestCase
{

    /**
     * The adapters with their type and the result keys they read, first choice first.
     *
     * @return array<string, array{class-string<AbstractOpenConnectorSink>, string, string, string}>
     */
    public static function adapterProvider(): array
    {
        return [
            'azure'    => [AzureDataLakeExportAdapter::class, 'azure_data_lake', 'etag', 'blobProperties'],
            'bigquery' => [BigQueryExportAdapter::class, 'bigquery', 'loadJobId', 'jobId'],
            'gcs'      => [GcsExportAdapter::class, 'gcs', 'generation', 'md5Hash'],
        ];
    }//end adapterProvider()

    /**
     * The adapter classes with their type slug, for tests that read no acknowledgement keys.
     *
     * @return array<string, array{0: class-string, 1: string}>
     */
    public static function adapterTypeProvider(): array
    {
        return array_map(static fn (array $row): array => [$row[0], $row[1]], self::adapterProvider());
    }//end adapterTypeProvider()

    /**
     * The adapter classes alone, for tests that need only the class.
     *
     * @return array<string, array{0: class-string}>
     */
    public static function adapterClassProvider(): array
    {
        return array_map(static fn (array $row): array => [$row[0]], self::adapterProvider());
    }//end adapterClassProvider()

    /**
     * Build an adapter.
     *
     * @param string $class The adapter class.
     *
     * @return AbstractOpenConnectorSink
     */
    private function adapter(string $class): AbstractOpenConnectorSink
    {
        return new $class($this->createStub(ContainerInterface::class), $this->createStub(LoggerInterface::class));
    }//end adapter()

    /**
     * Read the adapter's acknowledgement for a transfer result.
     *
     * @param AbstractOpenConnectorSink $adapter The adapter.
     * @param array<string, mixed>      $result  The transfer result.
     *
     * @return string
     */
    private function acknowledge(AbstractOpenConnectorSink $adapter, array $result): string
    {
        return (new ReflectionMethod($adapter, 'acknowledge'))->invoke($adapter, $result);
    }//end acknowledge()

    /**
     * Each adapter answers to its own destination type.
     *
     * @param string $class The adapter class.
     * @param string $type  The expected type.
     *
     * @return void
     */
    #[DataProvider('adapterTypeProvider')]
    public function testTypeSlug(string $class, string $type): void
    {
        $this->assertSame($type, $this->adapter($class)->getType());
    }//end testTypeSlug()

    /**
     * The first choice key wins over the second and over the path.
     *
     * @param string $class  The adapter class.
     * @param string $type   The type (unused).
     * @param string $first  The first-choice result key.
     * @param string $second The second-choice result key.
     *
     * @return void
     */
    #[DataProvider('adapterProvider')]
    public function testAcknowledgementPrefersTheFirstChoice(string $class, string $type, string $first, string $second): void
    {
        $adapter = $this->adapter($class);

        $this->assertSame(
            'one',
            $this->acknowledge($adapter, [$first => 'one', $second => 'two', 'path' => '/p'])
        );
        $this->assertSame('two', $this->acknowledge($adapter, [$second => 'two', 'path' => '/p']));
    }//end testAcknowledgementPrefersTheFirstChoice()

    /**
     * Without a service identifier the remote path is the acknowledgement, and without
     * that an empty string.
     *
     * @param string $class The adapter class.
     *
     * @return void
     */
    #[DataProvider('adapterClassProvider')]
    public function testAcknowledgementFallsBackToThePath(string $class): void
    {
        $adapter = $this->adapter($class);

        $this->assertSame('/exports/a.csv', $this->acknowledge($adapter, ['path' => '/exports/a.csv']));
        $this->assertSame('', $this->acknowledge($adapter, []));
    }//end testAcknowledgementFallsBackToThePath()

    /**
     * The three adapters do not share a type, so a destination picks exactly one.
     *
     * @return void
     */
    public function testTypesAreDistinct(): void
    {
        $types = array_map(
            fn (array $row): string => $this->adapter($row[0])->getType(),
            array_values(self::adapterProvider())
        );

        $this->assertCount(3, array_unique($types));
    }//end testTypesAreDistinct()
}//end class
