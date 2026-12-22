<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  com_finder
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Component\Finder\Administrator\Service\HTML;

use Joomla\Component\Finder\Administrator\Indexer\Language;
use Joomla\Component\Finder\Administrator\Indexer\Query as IndexerQuery;
use Joomla\Component\Finder\Administrator\Indexer\Token;
use Joomla\Component\Finder\Administrator\Service\HTML\Query;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Test class for \Joomla\Component\Finder\Administrator\Service\HTML\Query
 *
 * @since  __DEPLOY_VERSION__
 */
#[CoversMethod(Query::class, 'suggested')]
class QueryTest extends UnitTestCase
{
    /**
     * Data provider for suggested query cases.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function getSuggestedData(): array
    {
        return [
            'English lowercase in ignored' => [
                'personalty',
                [['term' => 'personalty', 'suggestion' => 'personality']],
                [],
                'personality',
            ],
            'English uppercase in ignored' => [
                'PERSONALTY',
                [['term' => 'personalty', 'suggestion' => 'personality']],
                [],
                'personality',
            ],
            'English mixed case in ignored' => [
                'Personalty',
                [['term' => 'personalty', 'suggestion' => 'personality']],
                [],
                'personality',
            ],
            'Russian lowercase in ignored' => [
                'дискк',
                [['term' => 'дискк', 'suggestion' => 'диски']],
                [],
                'диски',
            ],
            'Russian uppercase in ignored' => [
                'ДИСКК',
                [['term' => 'дискк', 'suggestion' => 'диски']],
                [],
                'диски',
            ],
            'Russian mixed case in ignored' => [
                'Дискк',
                [['term' => 'дискк', 'suggestion' => 'диски']],
                [],
                'диски',
            ],
            'Ukrainian lowercase in ignored' => [
                'особистстість',
                [['term' => 'особистстість', 'suggestion' => 'особистість']],
                [],
                'особистість',
            ],
            'Ukrainian uppercase in ignored' => [
                'ОСОБИСТСТІСТЬ',
                [['term' => 'особистстість', 'suggestion' => 'особистість']],
                [],
                'особистість',
            ],
            'Ukrainian mixed case in ignored' => [
                'Особистстість',
                [['term' => 'особистстість', 'suggestion' => 'особистість']],
                [],
                'особистість',
            ],
            'Greek lowercase with final sigma' => [
                'λέξις',
                [['term' => 'λέξις', 'suggestion' => 'λέξη']],
                [],
                'λέξη',
            ],
            'Greek uppercase with final sigma' => [
                'ΛΈΞΙΣ',
                [['term' => 'λέξις', 'suggestion' => 'λέξη']],
                [],
                'λέξη',
            ],
            'Greek mixed case' => [
                'Λέξις',
                [['term' => 'λέξις', 'suggestion' => 'λέξη']],
                [],
                'λέξη',
            ],
            'German lowercase eszett' => [
                'groß',
                [['term' => 'groß', 'suggestion' => 'große']],
                [],
                'große',
            ],
            'German uppercase capital eszett' => [
                'GROẞ',
                [['term' => 'groß', 'suggestion' => 'große']],
                [],
                'große',
            ],
            'Accented Latin lowercase' => [
                'café',
                [['term' => 'café', 'suggestion' => 'cafés']],
                [],
                'cafés',
            ],
            'Accented Latin uppercase' => [
                'CAFÉ',
                [['term' => 'café', 'suggestion' => 'cafés']],
                [],
                'cafés',
            ],
            'Accented Latin mixed case' => [
                'Café',
                [['term' => 'café', 'suggestion' => 'cafés']],
                [],
                'cafés',
            ],
            'Turkish capital dotted I' => [
                'İSTANBUL',
                [['term' => "i\u{0307}stanbul", 'suggestion' => 'istanbul']],
                [],
                'istanbul',
            ],
            'Turkish capital dotted I prefix does not corrupt following replacement' => [
                'İstanbul personalty',
                [['term' => 'personalty', 'suggestion' => 'personality']],
                [],
                'İstanbul personality',
            ],
            'Turkish mixed dotted I and ASCII I' => [
                'DİYARBAKIR',
                [['term' => "di\u{0307}yarbakir", 'suggestion' => 'diyarbakir']],
                [],
                'diyarbakir',
            ],
            'Turkish dotless lowercase i' => [
                'kış',
                [['term' => 'kış', 'suggestion' => 'yaz']],
                [],
                'yaz',
            ],
            'Combining diacritic NFD input' => [
                "CAFE\u{0301}",
                [['term' => "cafe\u{0301}", 'suggestion' => 'café']],
                [],
                'café',
            ],
            'Multiple misspelled words in one query' => [
                'PERSONALTY ДИСКК',
                [
                    ['term' => 'personalty', 'suggestion' => 'personality'],
                    ['term' => 'дискк', 'suggestion' => 'диски'],
                ],
                [],
                'personality диски',
            ],
            'Multiple suggestions do not re-replace earlier replacement' => [
                'FOO BAR',
                [
                    ['term' => 'foo', 'suggestion' => 'baz'],
                    ['term' => 'bar', 'suggestion' => 'foo'],
                ],
                [],
                'baz foo',
            ],
            'Valid English word alongside uppercase Cyrillic misspelling' => [
                'Joomla ДИСКК',
                [['term' => 'дискк', 'suggestion' => 'диски']],
                [['term' => 'joomla', 'suggestion' => null]],
                'Joomla диски',
            ],
            'Derived n-gram without suggestion does not block word suggestion' => [
                'Joomla ДИСКК',
                [
                    ['term' => 'joomla дискк', 'suggestion' => null, 'derived' => true],
                    ['term' => 'дискк', 'suggestion' => 'диски'],
                ],
                [['term' => 'joomla', 'suggestion' => null]],
                'Joomla диски',
            ],
            'Suggestion in included tokens only' => [
                'ДИСКК',
                [],
                [['term' => 'дискк', 'suggestion' => 'диски']],
                'диски',
            ],
            'Suggestions across both ignored and included tokens' => [
                'ДИСКК ОСОБИСТСТІСТЬ',
                [['term' => 'дискк', 'suggestion' => 'диски']],
                [['term' => 'особистстість', 'suggestion' => 'особистість']],
                'диски особистість',
            ],
            'Word boundary prevents partial substring replacement' => [
                'car cart CAR',
                [['term' => 'car', 'suggestion' => 'bus']],
                [],
                'bus cart bus',
            ],
            'Underscore separates tokens cleanly' => [
                'test_ДИСКК',
                [['term' => 'дискк', 'suggestion' => 'диски']],
                [['term' => 'test', 'suggestion' => null]],
                'test_диски',
            ],
            'Valid hyphenated token is preserved when sub-word has suggestion' => [
                'WELL-KNOWN WELL',
                [['term' => 'well', 'suggestion' => 'good']],
                [['term' => 'well-known', 'suggestion' => null]],
                'WELL-KNOWN good',
            ],
            'Hyphenated, apostrophe, and dotted numeric tokens' => [
                "WELL-KNWON O'CONNOR V1.2",
                [
                    ['term' => 'well-knwon', 'suggestion' => 'well-known'],
                    ['term' => "o'connor", 'suggestion' => "o'conner"],
                    ['term' => 'v1.2', 'suggestion' => 'v1.3'],
                ],
                [],
                "well-known o'conner v1.3",
            ],
            'Quoted phrase and search operators' => [
                '+"ДИСКК" (ОСОБИСТСТІСТЬ OR PERSONALTY)',
                [
                    ['term' => 'дискк', 'suggestion' => 'диски'],
                    ['term' => 'особистстість', 'suggestion' => 'особистість'],
                    ['term' => 'personalty', 'suggestion' => 'personality'],
                ],
                [],
                '+"диски" (особистість OR personality)',
            ],
            'Multi-word phrase token with extra spacing' => [
                '"FOO  BAR"',
                [],
                [['term' => 'foo bar', 'suggestion' => 'baz qux', 'phrase' => true]],
                '"baz qux"',
            ],
            'Phrase suggestion takes precedence over single-word suggestion' => [
                '"FOO BAR"',
                [['term' => 'foo', 'suggestion' => 'fux']],
                [['term' => 'foo bar', 'suggestion' => 'baz qux', 'phrase' => true]],
                '"baz qux"',
            ],
            'Special regex characters in query and suggestion' => [
                'test/ДИСКК? (PRCE)',
                [
                    ['term' => 'дискк', 'suggestion' => 'диски'],
                    ['term' => 'prce', 'suggestion' => '$100 \\1'],
                ],
                [],
                'test/диски? ($100 \\1)',
            ],
            'Empty query returns false' => [
                '',
                [['term' => 'дискк', 'suggestion' => 'диски']],
                [],
                false,
            ],
            'Empty term or empty suggestion returns false' => [
                'ДИСКК',
                [
                    ['term' => '', 'suggestion' => 'диски'],
                    ['term' => 'дискк', 'suggestion' => ''],
                ],
                [],
                false,
            ],
            'Invalid UTF-8 input returns false without unsafe fallback' => [
                "test \xFF ДИСКК",
                [['term' => 'дискк', 'suggestion' => 'диски']],
                [],
                false,
            ],
            'Missing suggestions returns false' => [
                'ДИСКК',
                [['term' => 'дискк', 'suggestion' => null]],
                [['term' => 'особистстість', 'suggestion' => null]],
                false,
            ],
            'Empty token lists returns false' => [
                'ДИСКК',
                [],
                [],
                false,
            ],
            'Unchanged query returns false' => [
                'диски',
                [['term' => 'диски', 'suggestion' => 'диски']],
                [],
                false,
            ],
        ];
    }

    /**
     * Tests Query::suggested() across ASCII, Cyrillic, and other Unicode scripts.
     *
     * @param   string        $input     The raw query input string.
     * @param   array         $ignored   Ignored token definitions.
     * @param   array         $included  Included token definitions.
     * @param   string|false  $expected  The expected suggested query or false.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('getSuggestedData')]
    public function testSuggested(string $input, array $ignored, array $included, string|false $expected): void
    {
        $query           = $this->createNoConstructorInstance(IndexerQuery::class);
        $query->input    = $input;
        $query->ignored  = array_map([$this, 'createToken'], $ignored);
        $query->included = array_map([$this, 'createToken'], $included);

        $this->assertSame($expected, Query::suggested($query));
    }

    /**
     * Verifies that test token terms match Finder's Language::tokenise() normalization.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testSuggestedWithTokenisedTerms(): void
    {
        $language = new Language('en');
        $input    = 'PERSONALTY ДИСКК ОСОБИСТСТІСТЬ ΛΈΞΙΣ GROẞ CAFÉ İSTANBUL';
        $terms    = $language->tokenise($input);

        $suggestions = [
            'personalty'       => 'personality',
            'дискк'            => 'диски',
            'особистстість'    => 'особистість',
            'λέξις'            => 'λέξη',
            'groß'             => 'große',
            'café'             => 'cafés',
            "i\u{0307}stanbul" => 'istanbul',
        ];

        $query        = $this->createNoConstructorInstance(IndexerQuery::class);
        $query->input = $input;

        foreach ($terms as $term) {
            $query->ignored[] = $this->createToken([
                'term'       => $term,
                'suggestion' => $suggestions[$term] ?? null,
            ]);
        }

        $this->assertSame(
            'personality диски особистість λέξη große cafés istanbul',
            Query::suggested($query)
        );
    }

    /**
     * Creates a Token instance without invoking the database-dependent constructor.
     *
     * @param   array  $data  Token properties.
     *
     * @return  Token
     *
     * @since   __DEPLOY_VERSION__
     */
    private function createToken(array $data): Token
    {
        $token             = $this->createNoConstructorInstance(Token::class);
        $token->term       = $data['term'];
        $token->suggestion = $data['suggestion'] ?? null;
        $token->phrase     = $data['phrase'] ?? false;
        $token->derived    = $data['derived'] ?? false;

        return $token;
    }

    /**
     * Instantiates a class without invoking its constructor.
     *
     * @param   class-string<T>  $class  The class name.
     *
     * @return  T
     *
     * @template T of object
     *
     * @since   __DEPLOY_VERSION__
     */
    private function createNoConstructorInstance(string $class): object
    {
        return (new \ReflectionClass($class))->newInstanceWithoutConstructor();
    }
}
