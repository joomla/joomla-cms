<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  com_finder
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Component\Finder\Administrator\Indexer;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\Component\Finder\Administrator\Indexer\Query;
use Joomla\Tests\Unit\UnitTestCase;

/**
 * Test class for \Joomla\Component\Finder\Administrator\Indexer\Query
 *
 * @since  __DEPLOY_VERSION__
 */
class QueryTest extends UnitTestCase
{
    /**
     * An omitted date filter must not trigger a PHP deprecation in StringHelper::strtolower().
     *
     * When only one of the two date filters is supplied (for example
     * `?w1=before&d1=2026-11-28` with d2/w2 omitted), Query::processDates() receives null
     * for the missing values from the dates Registry.
     *
     * @return  void
     *
     * @runInSeparateProcess
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testProcessDatesWithOmittedFiltersDoesNotDeprecate(): void
    {
        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnCallback(
            static fn ($string) => $string
        );

        $app = $this->createStub(CMSApplication::class);
        $app->method('get')->willReturnCallback(
            static fn ($key, $default = null) => $key === 'offset' ? 'UTC' : $default
        );
        $app->method('getLanguage')->willReturn($language);

        Factory::$application = $app;
        Factory::$language    = $language;

        /** @var Query $query */
        $query  = (new \ReflectionClass(Query::class))->newInstanceWithoutConstructor();
        $method = new \ReflectionMethod(Query::class, 'processDates');

        $deprecations = [];

        \set_error_handler(
            static function ($errno, $errstr) use (&$deprecations) {
                if ($errno === \E_DEPRECATED && \str_contains($errstr, 'mb_strtolower')) {
                    $deprecations[] = $errstr;
                }

                return true;
            }
        );

        try {
            $result = $method->invoke($query, '2026-11-28', null, 'before', null);
        } finally {
            \restore_error_handler();
        }

        $this->assertTrue($result);
        $this->assertSame([], $deprecations, 'processDates() must not pass null to StringHelper::strtolower().');
    }
}
