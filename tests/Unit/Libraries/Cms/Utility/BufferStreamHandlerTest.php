<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Utility
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Utility;

use Joomla\CMS\Utility\BufferStreamHandler;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for BufferStreamHandler.
 *
 * Most of the tests drive the wrapper methods directly, which needs no registration and keeps them
 * independent of one another. One test goes through a real buffer:// stream to prove the
 * registration works; the registration flag is process wide and is deliberately never reset.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Utility
 * @since       __DEPLOY_VERSION__
 */
#[TestDox('The buffer stream handler')]
class BufferStreamHandlerTest extends UnitTestCase
{
    /**
     * Opens a handler on a uniquely named buffer.
     *
     * @param   string  $mode  The mode to open with
     *
     * @return  BufferStreamHandler
     *
     * @since   __DEPLOY_VERSION__
     */
    private function openHandler(string $mode = 'w'): BufferStreamHandler
    {
        $handler    = new BufferStreamHandler();
        $openedPath = '';

        $handler->stream_open('buffer://' . uniqid('test', true), $mode, 0, $openedPath);

        return $handler;
    }

    /**
     * Tests that what is written can be read back.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('reads back what was written to it')]
    public function testWriteThenRead(): void
    {
        $handler = $this->openHandler();

        $this->assertSame(5, $handler->stream_write('hello'));
        $this->assertSame(5, $handler->stream_tell());
        $this->assertTrue($handler->stream_eof());

        $handler->stream_seek(0, SEEK_SET);

        $this->assertFalse($handler->stream_eof());
        $this->assertSame('hello', $handler->stream_read(5));
    }

    /**
     * Tests that reading moves the position along.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('moves its position along as it reads')]
    public function testReadingAdvancesThePosition(): void
    {
        $handler = $this->openHandler();
        $handler->stream_write('hello world');
        $handler->stream_seek(0, SEEK_SET);

        $this->assertSame('hello', $handler->stream_read(5));
        $this->assertSame(5, $handler->stream_tell());
        $this->assertSame(' world', $handler->stream_read(6));
        $this->assertSame(11, $handler->stream_tell());
    }

    /**
     * Tests that writing part way through the buffer overwrites rather than inserts.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('overwrites in place when it writes part way through')]
    public function testWritingInTheMiddleOverwrites(): void
    {
        $handler = $this->openHandler();
        $handler->stream_write('abcdef');

        $handler->stream_seek(2, SEEK_SET);
        $handler->stream_write('XY');

        $handler->stream_seek(0, SEEK_SET);

        $this->assertSame('abXYef', $handler->stream_read(6));
    }

    /**
     * Tests seeking from the start, the current position and the end.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('seeks from the start, the current position and the end')]
    public function testSeeking(): void
    {
        $handler = $this->openHandler();
        $handler->stream_write('abcdef');

        $this->assertTrue($handler->stream_seek(1, SEEK_SET));
        $this->assertSame(1, $handler->stream_tell());

        $this->assertTrue($handler->stream_seek(2, SEEK_CUR));
        $this->assertSame(3, $handler->stream_tell());

        $this->assertTrue($handler->stream_seek(-2, SEEK_END));
        $this->assertSame(4, $handler->stream_tell());
    }

    /**
     * Tests that a seek outside the buffer is refused.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('refuses a seek outside the buffer')]
    public function testSeekingOutsideTheBufferIsRefused(): void
    {
        $handler = $this->openHandler();
        $handler->stream_write('abcdef');

        $this->assertFalse($handler->stream_seek(100, SEEK_SET));
        $this->assertFalse($handler->stream_seek(-1, SEEK_SET));
        $this->assertFalse($handler->stream_seek(-100, SEEK_END));
    }

    /**
     * Tests that opening a buffer which was used before starts it empty again.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('starts a buffer empty when it is opened again')]
    public function testReopeningEmptiesTheBuffer(): void
    {
        $name       = 'buffer://' . uniqid('reopen', true);
        $openedPath = '';

        $first = new BufferStreamHandler();
        $first->stream_open($name, 'w', 0, $openedPath);
        $first->stream_write('some content');

        $second = new BufferStreamHandler();
        $second->stream_open($name, 'w', 0, $openedPath);

        $this->assertSame(0, $second->stream_tell());
        $this->assertTrue($second->stream_eof(), 'A freshly opened buffer holds nothing');
    }

    /**
     * Tests that the first write to a freshly opened buffer does not raise a deprecation.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('does not raise a deprecation on the first write to a buffer')]
    public function testFirstWriteDoesNotRaiseADeprecation(): void
    {
        $deprecations = [];

        set_error_handler(
            static function ($errno, $errstr) use (&$deprecations) {
                $deprecations[] = $errstr;

                return true;
            },
            E_DEPRECATED
        );

        try {
            $this->openHandler()->stream_write('hello');
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $deprecations);
    }

    /**
     * Tests that the wrapper works through the real stream functions once it is registered.
     *
     * The registration is process wide and the class guards against registering twice, so this is
     * the only test which registers and it does not undo it.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('works through the stream functions once it is registered')]
    public function testRegisteredWrapperWorks(): void
    {
        BufferStreamHandler::stream_register();

        $this->assertContains('buffer', stream_get_wrappers());

        $name   = 'buffer://' . uniqid('registered', true);
        $handle = fopen($name, 'w');

        $this->assertIsResource($handle);
        $this->assertSame(11, fwrite($handle, 'hello world'));

        rewind($handle);

        $this->assertSame('hello world', fread($handle, 11));

        fclose($handle);
    }
}
