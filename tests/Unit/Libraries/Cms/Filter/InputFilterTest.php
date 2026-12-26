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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for \Joomla\CMS\Filter\InputFilter.
 *
 * This covers only what the CMS adds on top of the filter package: the stripping of supplementary
 * unicode characters, the sanitising of base64 encoded SVGs in attributes, the punycode conversion
 * of mailto links, the instance cache and the list of forbidden file extensions. The general
 * cleaning matrix belongs to the tests of the filter package and is deliberately not repeated here.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Filter
 * @since       6.2.0
 */
#[TestDox('The CMS input filter')]
class InputFilterTest extends UnitTestCase
{
    /**
     * A four byte character, which is what the stripping is aimed at.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    private const EMOJI = "\u{1F600}";

    /**
     * The character the stripping puts in its place.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    private const REPLACEMENT = "\xE2\xAF\x91";

    /**
     * An SVG carrying both a script element and an event handler.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    private const DANGEROUS_SVG = '<svg xmlns="http://www.w3.org/2000/svg">'
        . '<script>alert(1)</script>'
        . '<circle cx="5" cy="5" r="4" onload="steal()"/>'
        . '</svg>';

    /**
     * Empties the instance cache, which is keyed by the constructor arguments and shared with the
     * rest of the suite.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function setUp(): void
    {
        parent::setUp();

        (new \ReflectionProperty(InputFilter::class, 'instances'))->setValue(null, []);
    }

    /**
     * Decodes the SVG out of an attribute the filter has produced.
     *
     * @param   string  $attribute  The attribute
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    private function decodeSvg(string $attribute): string
    {
        $this->assertMatchesRegularExpression('/base64,(.*)"/U', $attribute);

        preg_match('/base64,(.*)"/U', $attribute, $matches);

        return base64_decode($matches[1]);
    }

    /**
     * Runs a set of attributes through the filter.
     *
     * The attribute cleaning is protected and the only public way in, clean($source, 'html'),
     * cannot reach it for an image: the filter package drops the img element itself before the
     * attributes are ever looked at. The method is therefore driven directly.
     *
     * @param   array  $attributes  The attributes to clean
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    private function cleanAttributes(array $attributes): array
    {
        // The src attribute has to survive the filter package before the SVG handling can run
        $filter = new InputFilter([], ['src'], 0, 0);

        return (new \ReflectionMethod($filter, 'cleanAttributes'))->invoke($filter, $attributes);
    }

    /**
     * Builds an image source attribute around an SVG.
     *
     * @param   string  $svg  The SVG
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    private function svgAttribute(string $svg): string
    {
        return 'src="data:image/svg+xml;base64,' . base64_encode($svg) . '"';
    }

    /**
     * Tests that a script element inside an embedded SVG is removed.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('removes a script element from an embedded SVG')]
    public function testScriptIsRemovedFromAnEmbeddedSvg(): void
    {
        $cleaned = $this->cleanAttributes([$this->svgAttribute(self::DANGEROUS_SVG)]);

        $svg = $this->decodeSvg($cleaned[0]);

        $this->assertStringNotContainsString('script', $svg);
        $this->assertStringNotContainsString('alert', $svg);
    }

    /**
     * Tests that an event handler inside an embedded SVG is removed.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('removes an event handler from an embedded SVG')]
    public function testEventHandlerIsRemovedFromAnEmbeddedSvg(): void
    {
        $svg = $this->decodeSvg($this->cleanAttributes([$this->svgAttribute(self::DANGEROUS_SVG)])[0]);

        $this->assertStringNotContainsString('onload', $svg);
        $this->assertStringNotContainsString('steal', $svg);
    }

    /**
     * Tests that the legitimate drawing inside an embedded SVG survives.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('keeps the drawing inside an embedded SVG')]
    public function testDrawingSurvivesInAnEmbeddedSvg(): void
    {
        $svg = $this->decodeSvg($this->cleanAttributes([$this->svgAttribute(self::DANGEROUS_SVG)])[0]);

        $this->assertStringContainsString('<circle', $svg);
        $this->assertStringContainsString('r="4"', $svg);
    }

    /**
     * Tests that an SVG with nothing dangerous in it comes through intact.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('lets a harmless embedded SVG through')]
    public function testHarmlessSvgSurvives(): void
    {
        $harmless = '<svg xmlns="http://www.w3.org/2000/svg"><rect width="10" height="10"/></svg>';

        $svg = $this->decodeSvg($this->cleanAttributes([$this->svgAttribute($harmless)])[0]);

        $this->assertStringContainsString('<rect', $svg);
        $this->assertStringContainsString('width="10"', $svg);
    }

    /**
     * Tests that an SVG written with single quotes is sanitised too.
     *
     * The filter package normalises the quoting of every attribute before the SVG handling runs, so
     * a single quoted data uri reaches it in the double quoted form its pattern expects.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('sanitises an embedded SVG which was written with single quotes')]
    public function testSingleQuotedSvgIsAlsoSanitised(): void
    {
        $attribute = "src='data:image/svg+xml;base64," . base64_encode(self::DANGEROUS_SVG) . "'";

        $svg = $this->decodeSvg($this->cleanAttributes([$attribute])[0]);

        $this->assertStringNotContainsString('script', $svg);
        $this->assertStringNotContainsString('onload', $svg);
    }

    /**
     * Tests that an attribute without a data uri is left as it was.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('leaves an attribute without a data uri alone')]
    public function testAttributeWithoutADataUriIsUnchanged(): void
    {
        $this->assertSame(['src="plain.jpg"'], $this->cleanAttributes(['src="plain.jpg"']));
    }

    /**
     * Tests that a four byte character is replaced when the stripping is switched on.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('replaces a four byte character when the stripping is on')]
    public function testFourByteCharacterIsReplaced(): void
    {
        $filter = new InputFilter([], [], 0, 0, 1, 1);

        $this->assertSame('hi ' . self::REPLACEMENT . ' there', $filter->clean('hi ' . self::EMOJI . ' there'));
    }

    /**
     * Tests that the surrounding text is not damaged by the replacement.
     *
     * The pattern works on bytes rather than characters, so a mistake in it would eat the text on
     * either side of the character it replaces.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('leaves the text around a replaced character intact')]
    public function testSurroundingTextSurvivesTheReplacement(): void
    {
        $filter  = new InputFilter([], [], 0, 0, 1, 1);
        $cleaned = $filter->clean('before ' . self::EMOJI . ' after');

        $this->assertStringStartsWith('before ', $cleaned);
        $this->assertStringEndsWith(' after', $cleaned);
    }

    /**
     * Tests that a four byte character is left alone when the stripping is off.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('keeps a four byte character when the stripping is off')]
    public function testFourByteCharacterIsKeptByDefault(): void
    {
        $filter = new InputFilter([], [], 0, 0, 1, 0);

        $this->assertSame('hi ' . self::EMOJI . ' there', $filter->clean('hi ' . self::EMOJI . ' there'));
    }

    /**
     * Tests that the stripping walks into an array but leaves an object alone.
     *
     * The asymmetry is deliberate and documented in the method itself, so it is worth pinning.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('walks into an array but hands an object straight back')]
    public function testStrippingRecursesIntoArraysOnly(): void
    {
        $filter = new InputFilter([], [], 0, 0, 1, 1);
        $method = new \ReflectionMethod($filter, 'stripUSC');

        $this->assertSame(
            ['a' => self::REPLACEMENT, 'b' => ['c' => self::REPLACEMENT]],
            $method->invoke($filter, ['a' => self::EMOJI, 'b' => ['c' => self::EMOJI]])
        );

        $object = (object) ['property' => 'x' . self::EMOJI];

        $this->assertSame($object, $method->invoke($filter, $object), 'An object is handed straight back');
        $this->assertSame('x' . self::EMOJI, $object->property);
    }

    /**
     * Tests that the instance cache hands back the same object for the same arguments.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('caches an instance per set of arguments')]
    public function testInstancesAreCachedPerArguments(): void
    {
        $this->assertSame(InputFilter::getInstance(), InputFilter::getInstance());
        $this->assertNotSame(InputFilter::getInstance(), InputFilter::getInstance([], [], 0, 0, 1, 1));
    }

    /**
     * Tests the list of file extensions which may never be uploaded.
     *
     * Asserting the whole list means a silent removal from it fails the build, which is the point:
     * every entry is there because it can be executed by some server configuration.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('forbids a fixed list of executable file extensions')]
    public function testForbiddenExtensions(): void
    {
        $this->assertSame(
            [
                'asp', 'aspx', 'cgi', 'fcgi', 'inc', 'jar', 'java', 'phar', 'php', 'php3', 'php4', 'php5', 'php6', 'php7',
                'php8', 'php9', 'phps', 'pht', 'phtml', 'pl', 'py', 'sht', 'shtm', 'shtml', 'stm',
            ],
            InputFilter::FORBIDDEN_FILE_EXTENSIONS
        );
    }

    /**
     * Provides texts with and without mailto links and the result of the punycode conversion.
     *
     * @return  array
     *
     * @since   6.2.0
     */
    public static function emailToPunycodeProvider(): array
    {
        return [
            'ascii address is unchanged' => ['<a href="mailto:test@example.com">x</a>', '<a href="mailto:test@example.com">x</a>'],
            'ascii address with query'   => ['<a href="mailto:test@example.com?subject=a">x</a>', '<a href="mailto:test@example.com?subject=a">x</a>'],
            'utf-8 domain is converted'  => ['<a href="mailto:test@exämple.com">x</a>', '<a href="mailto:test@xn--exmple-cua.com">x</a>'],
            'utf-8 domain with query'    => ['<a href="mailto:test@exämple.com?subject=a">x</a>', '<a href="mailto:test@xn--exmple-cua.com?subject=a">x</a>'],
            'sub domain is converted'    => ['<a href="mailto:test@mail.exämple.com">x</a>', '<a href="mailto:test@mail.xn--exmple-cua.com">x</a>'],
            'umlaut domain is converted' => ['<a href="mailto:test@müller.de">x</a>', '<a href="mailto:test@xn--mller-kva.de">x</a>'],
            'every address is converted' => [
                '<a href="mailto:a@ä.de">1</a><a href="mailto:b@ö.de">2</a>',
                '<a href="mailto:a@xn--4ca.de">1</a><a href="mailto:b@xn--nda.de">2</a>',
            ],
            'plain text is unchanged'           => ['plain text here', 'plain text here'],
            'text without mailto is unchanged'  => ['Contact test@exämple.com today', 'Contact test@exämple.com today'],
            'unterminated address is unchanged' => ['"mailto:test@exämple.com', '"mailto:test@exämple.com'],
        ];
    }

    /**
     * Tests that the domains of mailto links are converted to punycode and everything else is left alone.
     *
     * @param   string  $input     The text to filter
     * @param   string  $expected  The expected result
     *
     * @return  void
     *
     * @since   6.2.0
     */
    #[DataProvider('emailToPunycodeProvider')]
    #[TestDox('converts the domains of mailto links to punycode and leaves everything else alone')]
    public function testEmailToPunycode(string $input, string $expected): void
    {
        $this->assertSame($expected, (new InputFilter())->emailToPunycode($input));
    }

    /**
     * Tests that the punycode conversion runs in linear time for long runs of dots.
     *
     * @return  void
     *
     * @since   6.2.0
     */
    #[TestDox('converts mailto links in linear time for long runs of dots')]
    public function testEmailToPunycodeLongDotRun(): void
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
     * Tests that the punycode conversion runs in linear time for many repeated mailto prefixes.
     *
     * @return  void
     *
     * @since   6.2.1
     */
    #[TestDox('converts mailto links in linear time for many repeated mailto prefixes')]
    #[RunInSeparateProcess]
    public function testEmailToPunycodeRepeatedPrefix(): void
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
}
