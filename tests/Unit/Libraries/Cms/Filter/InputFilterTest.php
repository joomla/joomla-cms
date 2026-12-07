<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Filter
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Filter;

use Joomla\CMS\Filter\InputFilter;
use Joomla\Tests\Unit\UnitTestCase;

/**
 * Test class for \Joomla\CMS\Filter\InputFilter.
 *
 * @since    5.4.0
 */
class InputFilterTest extends UnitTestCase
{
    /**
     * The size of a single read performed by InputFilter::isSafeFile().
     *
     * @var    integer
     *
     * @since  __DEPLOY_VERSION__
     */
    private const READ_CHUNK = 131072;

    /**
     * Temporary files created during the tests, removed on tear down.
     *
     * @var    string[]
     *
     * @since  __DEPLOY_VERSION__
     */
    private $tmpFiles = [];

    /**
     * @return  array
     *
     * @since   5.4.0
     */
    public static function emailToPunycodeProvider(): array
    {
        return [
            'ascii address is unchanged'        => ['<a href="mailto:test@example.com">x</a>', '<a href="mailto:test@example.com">x</a>'],
            'ascii address with query'          => ['<a href="mailto:test@example.com?subject=a">x</a>', '<a href="mailto:test@example.com?subject=a">x</a>'],
            'utf-8 domain is converted'         => ['<a href="mailto:test@exämple.com">x</a>', '<a href="mailto:test@xn--exmple-cua.com">x</a>'],
            'utf-8 domain with query'           => ['<a href="mailto:test@exämple.com?subject=a">x</a>', '<a href="mailto:test@xn--exmple-cua.com?subject=a">x</a>'],
            'sub domain is converted'           => ['<a href="mailto:test@mail.exämple.com">x</a>', '<a href="mailto:test@mail.xn--exmple-cua.com">x</a>'],
            'text without mailto is unchanged'  => ['Contact test@exämple.com today', 'Contact test@exämple.com today'],
            'unterminated address is unchanged' => ['"mailto:test@exämple.com', '"mailto:test@exämple.com'],
        ];
    }

    /**
     * @param   string  $input     The text to filter
     * @param   string  $expected  The expected result
     *
     * @return  void
     *
     * @since   5.4.0
     *
     * @dataProvider emailToPunycodeProvider
     * @testdox  Test that emailToPunycode converts mailto addresses and leaves everything else alone
     */
    public function testEmailToPunycode(string $input, string $expected)
    {
        $this->assertSame($expected, (new InputFilter())->emailToPunycode($input));
    }

    /**
     * @return  void
     *
     * @since   5.4.0
     *
     * @testdox  Test that emailToPunycode runs in linear time for long runs of dots
     */
    public function testEmailToPunycodeLongDotRun()
    {
        $filter = new InputFilter();
        $input  = '"mailto:a@' . str_repeat('.', 400000);

        $start  = microtime(true);
        $result = $filter->emailToPunycode($input);
        $time   = microtime(true) - $start;

        $this->assertSame($input, $result);
        // A quadratic pattern needs many seconds for this input, a linear one a few milliseconds
        $this->assertLessThan(1.0, $time);
    }

    /**
     * @testdox  Test that emailToPunycode runs in linear time for many repeated mailto prefixes
     *
     * @runInSeparateProcess
     *
     * @return  void
     *
     * @since   5.4.11
     */
    public function testEmailToPunycodeRepeatedPrefix()
    {
        // With JIT the quadratic case aborts early (JIT stack limit), without JIT it runs for seconds.
        // Own process: PHP caches the compiled pattern, so pcre.jit must be off before its first use.
        ini_set('pcre.jit', '0');

        $filter = new InputFilter();
        $input  = str_repeat('"mailto:', 12500) . 'a@b.c';

        $start  = microtime(true);
        $result = $filter->emailToPunycode($input);
        $time   = microtime(true) - $start;

        $this->assertSame($input, $result);
        $this->assertLessThan(1.0, $time);
    }

    /**
     * Remove any temporary files created during a test.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        foreach ($this->tmpFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }

        $this->tmpFiles = [];

        parent::tearDown();
    }

    /**
     * Write the given content to a temporary file and return a file descriptor
     * array in the shape expected by InputFilter::isSafeFile().
     *
     * @param   string  $content  The raw file content.
     * @param   string  $name     The reported (intended) file name.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    private function descriptorFor(string $content, string $name): array
    {
        $path = tempnam(sys_get_temp_dir(), 'jfilter');
        file_put_contents($path, $content);
        $this->tmpFiles[] = $path;

        return [
            'name'     => $name,
            'type'     => 'application/octet-stream',
            'tmp_name' => $path,
            'error'    => 0,
            'size'     => \strlen($content),
        ];
    }

    /**
     * A dangerous signature that straddles a read boundary must still be
     * detected. Here the 17-byte "__HALT_COMPILER()" phar stub is positioned so
     * that 11 of its bytes fall before the boundary, which previously defeated
     * the (too small) overlap that is carried over between reads.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     *
     * @testdox  Test that isSafeFile detects a phar stub spanning the read boundary
     */
    public function testIsSafeFileDetectsPharStubAcrossReadBoundary()
    {
        $stub    = '__HALT_COMPILER()';
        $content = str_repeat('A', self::READ_CHUNK - 11) . $stub . str_repeat('B', 50000);

        $this->assertFalse(
            InputFilter::isSafeFile($this->descriptorFor($content, 'evil.jpg')),
            'A phar stub spanning the read boundary must be detected as unsafe'
        );
    }

    /**
     * The same detection must hold at a later read boundary, not just the first.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     *
     * @testdox  Test that isSafeFile detects a phar stub spanning a later read boundary
     */
    public function testIsSafeFileDetectsPharStubAcrossSecondReadBoundary()
    {
        $stub    = '__HALT_COMPILER()';
        $content = str_repeat('A', (2 * self::READ_CHUNK) - 11) . $stub . str_repeat('B', 10000);

        $this->assertFalse(
            InputFilter::isSafeFile($this->descriptorFor($content, 'evil.jpg')),
            'A phar stub spanning a later read boundary must also be detected as unsafe'
        );
    }

    /**
     * A PHP open tag spanning the read boundary must still be detected.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     *
     * @testdox  Test that isSafeFile detects a php tag spanning the read boundary
     */
    public function testIsSafeFileDetectsPhpTagAcrossReadBoundary()
    {
        $content = str_repeat('A', self::READ_CHUNK - 3) . '<?php echo 1;' . str_repeat('B', 1000);

        $this->assertFalse(
            InputFilter::isSafeFile($this->descriptorFor($content, 'evil.png')),
            'A <?php tag spanning the read boundary must be detected as unsafe'
        );
    }

    /**
     * A large, benign file that contains none of the scanned signatures must
     * not be falsely reported as unsafe.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     *
     * @testdox  Test that isSafeFile still accepts a large file without any dangerous signature
     */
    public function testIsSafeFileAllowsLargeBenignFile()
    {
        $content = str_repeat("\x89PNG\r\n\x1a\n", 60000);

        $this->assertTrue(
            InputFilter::isSafeFile($this->descriptorFor($content, 'image.png')),
            'A large file without any dangerous signature must be considered safe'
        );
    }
}
