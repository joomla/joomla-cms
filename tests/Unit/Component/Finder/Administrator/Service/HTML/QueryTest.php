<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  com_finder
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Component\Finder\Administrator\Service\HTML;

use Joomla\Component\Finder\Administrator\Indexer\Query as IndexerQuery;
use Joomla\Component\Finder\Administrator\Indexer\Token;
use Joomla\Component\Finder\Administrator\Service\HTML\Query;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversMethod;

/**
 * Test class for \Joomla\Component\Finder\Administrator\Service\HTML\Query
 *
 * @since  __DEPLOY_VERSION__
 */
#[CoversMethod(Query::class, 'suggested')]
class QueryTest extends UnitTestCase
{
    /**
     * @return void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testSuggestedReplacesTokensWithoutCaseSensitivity(): void
    {
        $cases = [
            ['included', 'PERSONALTY', 'personalty', 'personality', 'personality'],
            ['included', 'ДИСКК', 'дискк', 'диски', 'диски'],
            ['ignored', 'ОСОБИСТСТІСТЬ', 'особистстість', 'особистість', 'особистість'],
            ['included', 'найкращий ДИСКК зараз', 'дискк', 'диски', 'найкращий диски зараз'],
            ['ignored', 'PERSONALTY', 'personalty', 'personality', 'personality'],
        ];

        foreach ($cases as [$group, $input, $term, $suggestion, $expected]) {
            $token             = (new \ReflectionClass(Token::class))->newInstanceWithoutConstructor();
            $token->term       = $term;
            $token->suggestion = $suggestion;

            $query           = (new \ReflectionClass(IndexerQuery::class))->newInstanceWithoutConstructor();
            $query->input    = $input;
            $query->{$group} = [$token];

            $this->assertSame($expected, Query::suggested($query), $input);
        }
    }
}
