<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Plugin.System.Schemaorg
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Plugin\System\Schemaorg\Extension;

use Joomla\Plugin\System\Schemaorg\Extension\Schemaorg;
use PHPUnit\Framework\TestCase;

/**
 * Test class for the schemaorg system plugin.
 *
 * @since  6.2.0
 */
class SchemaorgTest extends TestCase
{
        /**
         * Invoke the private cleanup method without booting the plugin.
         *
         * @param   array  $schema  The schema data to clean up.
         *
         * @return  array
         *
         * @since   6.2.0
         */
        private function cleanupSchema(array $schema): array
        {
                $plugin = (new \ReflectionClass(Schemaorg::class))->newInstanceWithoutConstructor();
                $method = new \ReflectionMethod(Schemaorg::class, 'cleanupSchema');

                return $method->invoke($plugin, $schema);
        }

        /**
         * @since  6.2.0
         */
        public function testCleanupSchemaKeepsZeroValues(): void
        {
                $result = $this->cleanupSchema([
                        '@type'       => 'Product',
                        'price'       => 0,
                        'ratingValue' => '0',
                        'weight'      => 0.0,
                ]);

                $this->assertSame(0, $result['price']);
                $this->assertSame('0', $result['ratingValue']);
                $this->assertSame(0.0, $result['weight']);
        }

        /**
         * @since  6.2.0
         */
        public function testCleanupSchemaRemovesEmptyValues(): void
        {
                $result = $this->cleanupSchema([
                        '@type'       => 'Product',
                        'name'        => '',
                        'description' => null,
                        'image'       => [],
                        'sku'         => 'example',
                ]);

                $this->assertSame(['@type' => 'Product', 'sku' => 'example'], $result);
        }

        /**
         * @since  6.2.0
         */
        public function testCleanupSchemaKeepsNestedZeroValues(): void
        {
                $result = $this->cleanupSchema([
                        '@type'  => 'Product',
                        'offers' => [
                                '@type'         => 'Offer',
                                'price'         => 0,
                                'priceCurrency' => '',
                        ],
                ]);

                $this->assertSame(['@type' => 'Offer', 'price' => 0], $result['offers']);
        }
}
