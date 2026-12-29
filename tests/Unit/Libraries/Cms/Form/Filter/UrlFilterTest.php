<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Form
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Form\Filter;

use Joomla\CMS\Filter\InputFilter;
use Joomla\CMS\Form\Filter\UrlFilter;
use Joomla\CMS\Uri\Uri;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for UrlFilter.
 *
 * This is the only filter in the group which reads its element and needs an environment: the
 * branches which build an internal link resolve Uri::root(), which needs both the server variables
 * and a container holding the configuration. The group, input registry and form are still not read,
 * so they are passed as null.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Form
 * @since       __DEPLOY_VERSION__
 */
#[BackupGlobals(true)]
#[TestDox('The url form filter')]
class UrlFilterTest extends UnitTestCase
{
    /**
     * Sets up the server variables and the container Uri::root() resolves through.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpContainer();
        $this->setStaticProperty(InputFilter::class, 'instances', []);

        Uri::reset();

        $_SERVER['HTTP_HOST']   = 'www.example.com:80';
        $_SERVER['SCRIPT_NAME'] = '/joomla/index.php';
        $_SERVER['PHP_SELF']    = '/joomla/index.php';
        $_SERVER['REQUEST_URI'] = '/joomla/index.php?var=value';
    }

    /**
     * Resets the static Uri caches, which are not covered by the Factory snapshot.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        Uri::reset();

        parent::tearDown();
    }

    /**
     * A field of type url.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    private const URL_FIELD = '<field name="unittest" type="url" filter="url" />';

    /**
     * A relative field of type url.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    private const RELATIVE_URL_FIELD = '<field name="unittest" type="url" filter="url" relative="true" />';

    /**
     * A field of another type which uses the url filter.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    private const TEXT_FIELD = '<field name="unittest" type="text" filter="url" />';

    /**
     * Test data for the testFilter method.
     *
     * Uri::root() is not available while the data providers run, so expected values which depend on
     * it use the placeholders {root} for Uri::root() and {path} for Uri::root(true).
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function dataFilter(): array
    {
        return [
            // A value which already carries a protocol is handed back unchanged.
            'https with path, query and fragment' => [
                self::URL_FIELD,
                'https://example.com/path?q=1#frag',
                'https://example.com/path?q=1#frag',
            ],
            'http'              => [self::URL_FIELD, 'http://example.com', 'http://example.com'],
            'already punycoded' => [self::URL_FIELD, 'https://xn--mller-kva.de/pfad', 'https://xn--mller-kva.de/pfad'],

            // An empty value is rejected as boolean false rather than an empty string. The check is
            // empty(), so the string "0" is rejected too.
            'empty string' => [self::URL_FIELD, '', false],
            'null'         => [self::URL_FIELD, null, false],
            'string zero'  => [self::URL_FIELD, '0', false],

            // A value without a protocol is treated as an external link.
            'host without a protocol'          => [self::URL_FIELD, 'www.example.com', 'http://www.example.com'],
            'host and path without a protocol' => [self::URL_FIELD, 'example.com/path', 'http://example.com/path'],

            // A link which starts with index.php gets the site root prepended.
            'internal link' => [self::URL_FIELD, 'index.php?option=com_content', '{root}index.php?option=com_content'],

            // The characters which are never valid in a uri are removed.
            'double quote is removed'    => [self::URL_FIELD, 'https://example.com/a"b', 'https://example.com/ab'],
            'angle brackets are removed' => [self::URL_FIELD, '<script>https://example.com', 'https://example.com'],

            'surrounding whitespace is trimmed' => [self::URL_FIELD, '  https://example.com  ', 'https://example.com'],

            // Only the host is converted to punycode, the path is left as it was.
            'internationalised host is punycoded' => [self::URL_FIELD, 'https://müller.de/pfad', 'https://xn--mller-kva.de/pfad'],

            // A relative field prefixes a bare path with the site path, and leaves an absolute path
            // and a value with a protocol alone.
            'relative field prefixes a bare path'          => [self::RELATIVE_URL_FIELD, 'some/page', '{path}/some/page'],
            'relative field keeps an absolute path'        => [self::RELATIVE_URL_FIELD, '/already/absolute', '/already/absolute'],
            'relative field keeps a value with a protocol' => [self::RELATIVE_URL_FIELD, 'https://example.com', 'https://example.com'],

            // The relative branch is only reachable for fields of type url, so a text field holding a
            // bare value is turned into an external link.
            'non url field treats the value as external' => [self::TEXT_FIELD, 'www.example.com', 'http://www.example.com'],
        ];
    }

    /**
     * Tests that a value is filtered to the expected url.
     *
     * @param   string        $field     The XML of the form field
     * @param   string|null   $value     The raw form field value
     * @param   string|false  $expected  The expected filtered value, with {root} and {path} placeholders
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('dataFilter')]
    #[TestDox('filters a url value')]
    public function testFilter(string $field, ?string $value, string|false $expected): void
    {
        $filter = new UrlFilter();

        if (\is_string($expected)) {
            $expected = strtr($expected, ['{root}' => Uri::root(), '{path}' => Uri::root(true)]);
        }

        $this->assertSame($expected, $filter->filter(new \SimpleXMLElement($field), $value, null, null, null));
    }
}
