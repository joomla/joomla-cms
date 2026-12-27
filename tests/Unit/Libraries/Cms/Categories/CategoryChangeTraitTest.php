<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Categories
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Categories;

use Joomla\CMS\Categories\CategoryChangeTrait;
use Joomla\CMS\Table\Table;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Test class for CategoryChangeTrait.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Categories
 * @since       6.2.2
 */
class CategoryChangeTraitTest extends UnitTestCase
{
    /**
     * The asset the identity was asked to authorise against.
     *
     * @var    string|null
     */
    private ?string $authorisedAsset = null;

    /**
     * A controller using the trait, with a recording identity.
     *
     * @return  object
     */
    private function createController(): object
    {
        $test = $this;

        return new class ($test) {
            use CategoryChangeTrait;

            public $app;

            protected $option = 'com_content';

            public function __construct($test)
            {
                $identity = new class ($test) {
                    public function __construct(private $test)
                    {
                    }

                    public function authorise($action, $asset)
                    {
                        $this->test->recordAuthorisedAsset($asset);

                        return true;
                    }
                };

                $this->app = new class ($identity) {
                    public function __construct(private $identity)
                    {
                    }

                    public function getIdentity()
                    {
                        return $this->identity;
                    }
                };
            }

            public function add(array $data): bool
            {
                return $this->allowCategoryAdd($data);
            }

            public function change(Table $table, int $recordId, array $data): bool
            {
                return $this->allowCategoryChange($table, $recordId, $data);
            }
        };
    }

    public function recordAuthorisedAsset(string $asset): void
    {
        $this->authorisedAsset = $asset;
    }

    public static function catidProvider(): array
    {
        return [
            'integer'                => [300, 300],
            'integer string'         => ['300', 300],
            'signed string'          => ['+300', 300],
            'padded string'          => [' 300 ', 300],
            'tab and newline padded' => ["\t300\n", 300],
            'leading zeros'          => ['000300', 300],
            'signed leading zeros'   => ['+000300', 300],
            'maximum integer'        => [PHP_INT_MAX, PHP_INT_MAX],
            'maximum integer string' => [(string) PHP_INT_MAX, PHP_INT_MAX],
            'padded maximum integer' => ['000' . PHP_INT_MAX, PHP_INT_MAX],
        ];
    }

    public static function noCategoryProvider(): array
    {
        return [
            'null'          => [null],
            'empty string'  => [''],
            'zero'          => [0],
            'zero string'   => ['0'],
            'signed zero'   => ['+0'],
            'leading zeros' => ['000'],
            'new category'  => ['#new#My category'],
            'padded new'    => [' #new#My category '],
        ];
    }

    public static function nonIntegerCatidProvider(): array
    {
        return [
            'fraction'               => ['299.6'],
            'half'                   => ['299.5'],
            'fraction down'          => ['299.4'],
            'decimal integer'        => ['300.0'],
            'leading decimal point'  => ['.300'],
            'trailing decimal point' => ['300.'],
            'exponent integer'       => ['0.300e3'],
            'exponent fraction'      => ['2.996e2'],
            'exponent uppercase'     => ['3E2'],
            'float integer'          => [300.0],
            'float fraction'         => [299.6],
            'float negative zero'    => [-0.0],
            'float infinity'         => [INF],
            'float not a number'     => [NAN],
            'trailing text'          => ['300abc'],
            'leading text'           => ['abc300'],
            'text name'              => ['My category'],
            'hexadecimal'            => ['0x12c'],
            'binary'                 => ['0b100101100'],
            'underscore separator'   => ['3_00'],
            'comma separator'        => ['3,00'],
            'internal space'         => ['3 00'],
            'unicode digits'         => ['٣٠٠'],
            'fullwidth digits'       => ['３００'],
            'boolean true'           => [true],
            'boolean false'          => [false],
            'array'                  => [['300']],
            'empty array'            => [[]],
            'object'                 => [new \stdClass()],
            'negative integer'       => [-300],
            'negative string'        => ['-300'],
            'negative zero string'   => ['-0'],
            'overflow string'        => [PHP_INT_MAX . '0'],
            'signed overflow'        => ['+' . PHP_INT_MAX . '0'],
            'huge string'            => [str_repeat('9', 30)],
            'whitespace only'        => ['   '],
            'sign only'              => ['+'],
            'double sign'            => ['++300'],
            'mixed sign'             => ['+-300'],
            'new prefix incomplete'  => ['#new'],
            'new prefix doubled'     => ['##new#My category'],
        ];
    }

    /**
     * An integer category id is checked in that category.
     */
    #[DataProvider('catidProvider')]
    public function testCreateIsCheckedInCategory($catid, int $expected): void
    {
        $this->authorisedAsset = null;

        $this->assertTrue($this->createController()->add(['catid' => $catid]));
        $this->assertSame('com_content.category.' . $expected, $this->authorisedAsset);
    }

    /**
     * No category, or a new category given as text with the "#new#" prefix,
     * which the model creates, is not checked here.
     */
    #[DataProvider('noCategoryProvider')]
    public function testCreateWithoutCategoryIsNotChecked($catid): void
    {
        $this->authorisedAsset = null;

        $this->assertTrue($this->createController()->add(['catid' => $catid]));
        $this->assertNull($this->authorisedAsset);
    }

    public function testCreateWithoutCatidKeyIsNotChecked(): void
    {
        $this->authorisedAsset = null;

        $this->assertTrue($this->createController()->add([]));
        $this->assertNull($this->authorisedAsset);
    }

    /**
     * A category id is a non-negative integer, so anything else is rejected
     * rather than converted: an integer cast would check category 299 for
     * "299.6", but the database would round it and store the record in
     * category 300. A negative or overflowing value would be checked
     * against a category which cannot be the one stored either.
     */
    #[DataProvider('nonIntegerCatidProvider')]
    public function testCreateWithNonIntegerCatidIsRefused($catid): void
    {
        $this->authorisedAsset = null;

        $this->assertFalse($this->createController()->add(['catid' => $catid]));
        $this->assertNull($this->authorisedAsset);
    }

    #[DataProvider('nonIntegerCatidProvider')]
    public function testMoveWithNonIntegerCatidIsRefused($catid): void
    {
        $table        = $this->createMock(Table::class);
        $table->catid = 299;
        $table->method('load')->willReturn(true);

        $this->authorisedAsset = null;

        // Must not take the no-change shortcut for category 299 either.
        $this->assertFalse($this->createController()->change($table, 1, ['catid' => $catid]));
        $this->assertNull($this->authorisedAsset);
    }

    public function testMoveWithinSameCategoryIsNotChecked(): void
    {
        $table        = $this->createMock(Table::class);
        $table->catid = 299;
        $table->method('load')->willReturn(true);

        $this->authorisedAsset = null;

        $this->assertTrue($this->createController()->change($table, 1, ['catid' => '299']));
        $this->assertNull($this->authorisedAsset);
    }

    public function testMoveToAnotherCategoryIsCheckedInTargetCategory(): void
    {
        $table        = $this->createMock(Table::class);
        $table->catid = 299;
        $table->method('load')->willReturn(true);

        $this->authorisedAsset = null;

        $this->assertTrue($this->createController()->change($table, 1, ['catid' => '300']));
        $this->assertSame('com_content.category.300', $this->authorisedAsset);
    }
}
