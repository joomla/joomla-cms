<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  com_finder
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Component\Finder\Administrator\Indexer;

use Joomla\Component\Finder\Administrator\Indexer\Indexer;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Test class for the batch handling of \Joomla\Component\Finder\Administrator\Indexer\Indexer
 *
 * @since  __DEPLOY_VERSION__
 */
#[CoversMethod(Indexer::class, 'isBatchFull')]
#[CoversMethod(Indexer::class, 'getMemoryLimit')]
class IndexerTest extends UnitTestCase
{
    /**
     * Creates an indexer state for the batch checks.
     *
     * @param   int    $batchOffset   The number of items indexed in the current batch.
     * @param   float  $batchMaxTime  The maximum time of a batch, 0 for no limit.
     * @param   float  $runningFor    How many seconds ago the batch started.
     * @param   int    $memoryLimit   The memory limit of the indexer in bytes, 0 for no limit.
     *
     * @return  \stdClass
     *
     * @since   __DEPLOY_VERSION__
     */
    private function createState(int $batchOffset, float $batchMaxTime = 0, float $runningFor = 0, int $memoryLimit = 0): \stdClass
    {
        $state               = new \stdClass();
        $state->batchSize    = Indexer::BATCH_SIZE;
        $state->batchOffset  = $batchOffset;
        $state->batchMaxTime = $batchMaxTime;
        $state->batchStart   = microtime(true) - $runningFor;
        $state->memoryLimit  = $memoryLimit;

        return $state;
    }

    /**
     * @return void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testBatchIsFullWhenTheItemLimitIsReached(): void
    {
        $this->assertFalse(Indexer::isBatchFull($this->createState(Indexer::BATCH_SIZE - 1)));
        $this->assertTrue(Indexer::isBatchFull($this->createState(Indexer::BATCH_SIZE)));
    }

    /**
     * @return void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testBatchIsFullWhenTheTimeLimitIsReached(): void
    {
        $this->assertFalse(Indexer::isBatchFull($this->createState(1, 5.0, 1.0)));
        $this->assertTrue(Indexer::isBatchFull($this->createState(1, 5.0, 6.0)));
    }

    /**
     * @return void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testTimeLimitIsIgnoredWhenDisabled(): void
    {
        $this->assertFalse(Indexer::isBatchFull($this->createState(1, 0, 3600.0)));
    }

    /**
     * @return void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testBatchIsFullWhenTheMemoryLimitIsExceeded(): void
    {
        $this->assertTrue(Indexer::isBatchFull($this->createState(1, 0, 0, 1)));
        $this->assertFalse(Indexer::isBatchFull($this->createState(1, 0, 0, memory_get_usage() + 100 * 1024 * 1024)));
    }

    /**
     * @return void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testMemoryLimitIsIgnoredWhenUnlimited(): void
    {
        $this->assertFalse(Indexer::isBatchFull($this->createState(1, 0, 0, 0)));
    }

    /**
     * @return void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testFirstItemOfABatchIsAlwaysIndexed(): void
    {
        $this->assertFalse(Indexer::isBatchFull($this->createState(0, 5.0, 60.0, 1)));
    }

    /**
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function memoryLimitProvider(): array
    {
        return [
            'megabytes' => ['128M', (int) (128 * 1024 * 1024 * Indexer::MEMORY_LIMIT_RATIO)],
            'gigabytes' => ['1G', (int) (1024 * 1024 * 1024 * Indexer::MEMORY_LIMIT_RATIO)],
            'kilobytes' => ['65536K', (int) (65536 * 1024 * Indexer::MEMORY_LIMIT_RATIO)],
            'bytes'     => ['134217728', (int) (134217728 * Indexer::MEMORY_LIMIT_RATIO)],
            'unlimited' => ['-1', 0],
            'empty'     => ['', 0],
        ];
    }

    /**
     * @param   string  $limit     The memory limit in php.ini notation.
     * @param   int     $expected  The expected memory limit of the indexer in bytes.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('memoryLimitProvider')]
    public function testGetMemoryLimit(string $limit, int $expected): void
    {
        $this->assertSame($expected, Indexer::getMemoryLimit($limit));
    }
}
