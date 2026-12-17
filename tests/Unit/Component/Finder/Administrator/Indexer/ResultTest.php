<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  com_finder
 *
 * @copyright   (C) 2021 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Component\Finder\Administrator\Indexer;

use Joomla\Component\Finder\Administrator\Indexer\Indexer;
use Joomla\Component\Finder\Administrator\Indexer\Result;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversMethod;

/**
 * Test class for \Joomla\Component\Finder\Administrator\Indexer\Result
 *
 * @since  4.1.3
 */
#[CoversMethod(Result::class, 'unserialize')]
#[CoversMethod(Result::class, 'serialize')]
#[CoversMethod(Result::class, '__serialize')]
#[CoversMethod(Result::class, '__unserialize')]
#[CoversMethod(Result::class, 'addInstruction')]
#[CoversMethod(Result::class, 'removeInstruction')]
#[CoversMethod(Result::class, 'getPropertyFormats')]
class ResultTest extends UnitTestCase
{
    /**
     * @return void
     *
     * @throws \ReflectionException
     *
     * @since   4.1.3
     */
    public function testSerialize(): void
    {
        /** @var Result $obj */
        $obj = $this->createNoConstructorMock();
        $obj->setElement('this', 'that');
        $obj->title = 'MyTitle';

        // Test the `serialize` method provided by the object - Pre PHP 8.1 deprecated style
        $this->assertIsString(
            $obj->serialize($obj)
        );

        // Test PHP `serialize` the object - PHP 8.1+ style (uses magic methods)
        $this->assertSame(
            'that',
            unserialize(serialize($obj))->getElement('this')
        );

        $obj->title = 'MyTitle2';
        $this->assertSame(
            'MyTitle2',
            unserialize(serialize($obj))->title
        );
    }

    /**
     * @return void
     *
     * @throws \ReflectionException
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testSerializeKeepsThePropertyFormats(): void
    {
        /** @var Result $obj */
        $obj = $this->createNoConstructorMock();
        $obj->addInstruction(Indexer::TEXT_CONTEXT, 'file', 'rtf');

        $this->assertSame(['file' => 'rtf'], unserialize(serialize($obj))->getPropertyFormats());

        // The serialised data is used for the signature of an item, so a changed format has to change it as well.
        $signature = md5(serialize($obj));
        $obj->addInstruction(Indexer::TEXT_CONTEXT, 'file', 'txt');

        $this->assertNotSame($signature, md5(serialize($obj)));
    }

    /**
     * @return void
     *
     * @throws \ReflectionException
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testUnserializeDataOfOlderVersions(): void
    {
        /** @var Result $obj */
        $obj        = $this->createNoConstructorMock();
        $obj->title = 'MyTitle';
        $obj->setElement('this', 'that');

        // Objects stored in the index by older versions don't contain the formats yet
        $data = $obj->__serialize();
        array_pop($data);

        /** @var Result $restored */
        $restored = $this->createNoConstructorMock();
        $restored->__unserialize($data);

        $this->assertSame('MyTitle', $restored->title);
        $this->assertSame('that', $restored->getElement('this'));
        $this->assertSame([], $restored->getPropertyFormats());
    }

    /**
     * @return void
     *
     * @throws \ReflectionException
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testAddInstructionWithFormat(): void
    {
        /** @var Result $obj */
        $obj = $this->createNoConstructorMock();

        $this->assertSame([], $obj->getPropertyFormats());

        $obj->addInstruction(Indexer::TEXT_CONTEXT, 'file', 'rtf');

        $this->assertContains('file', $obj->getInstructions()[Indexer::TEXT_CONTEXT]);
        $this->assertSame(['file' => 'rtf'], $obj->getPropertyFormats());
    }

    /**
     * @return void
     *
     * @throws \ReflectionException
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testAddInstructionWithoutFormatKeepsTheFormat(): void
    {
        /** @var Result $obj */
        $obj = $this->createNoConstructorMock();

        $obj->addInstruction(Indexer::TEXT_CONTEXT, 'notes');

        $this->assertContains('notes', $obj->getInstructions()[Indexer::TEXT_CONTEXT]);
        $this->assertSame([], $obj->getPropertyFormats(), 'Without a format the property uses the default of the indexer');

        $obj->addInstruction(Indexer::TEXT_CONTEXT, 'notes', 'txt');
        $obj->addInstruction(Indexer::TEXT_CONTEXT, 'notes');

        $this->assertSame(['notes' => 'txt'], $obj->getPropertyFormats());
    }

    /**
     * @return void
     *
     * @throws \ReflectionException
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testAddInstructionChangesTheFormatOfADefaultProperty(): void
    {
        /** @var Result $obj */
        $obj = $this->createNoConstructorMock();

        $before = $obj->getInstructions();

        $obj->addInstruction(Indexer::TEXT_CONTEXT, 'body', 'rtf');

        $this->assertSame($before, $obj->getInstructions(), 'The property is not added a second time');
        $this->assertSame(['body' => 'rtf'], $obj->getPropertyFormats());
    }

    /**
     * @return void
     *
     * @throws \ReflectionException
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testAddInstructionIgnoresUnknownGroups(): void
    {
        /** @var Result $obj */
        $obj = $this->createNoConstructorMock();

        $before = $obj->getInstructions();

        $obj->addInstruction(99, 'file', 'rtf');

        $this->assertSame($before, $obj->getInstructions());
        $this->assertSame([], $obj->getPropertyFormats());
    }

    /**
     * @return void
     *
     * @throws \ReflectionException
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testRemoveInstructionRemovesTheFormat(): void
    {
        /** @var Result $obj */
        $obj = $this->createNoConstructorMock();

        $obj->addInstruction(Indexer::TEXT_CONTEXT, 'file', 'rtf');
        $obj->addInstruction(Indexer::META_CONTEXT, 'file');

        $obj->removeInstruction(Indexer::TEXT_CONTEXT, 'file');

        $this->assertNotContains('file', $obj->getInstructions()[Indexer::TEXT_CONTEXT]);
        $this->assertSame(['file' => 'rtf'], $obj->getPropertyFormats(), 'The property is still processed in another group');

        $obj->removeInstruction(Indexer::META_CONTEXT, 'file');

        $this->assertSame([], $obj->getPropertyFormats());
    }

    /**
     * Useful method to mock the Result class so that the constructor doesn't call
     * ComponentHelper which requires a db connection and full Joomla stack running.
     *
     * @param $class string
     *
     * @return object<Result>
     *
     * @throws \ReflectionException
     *
     * @since  4.1.3
     */
    private function createNoConstructorMock($class = Result::class): object
    {
        return (new \ReflectionClass($class))->newInstanceWithoutConstructor();
    }
}
