<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Component.Finder
 *
 * @copyright   (C) 2011 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Component\Finder\Site\Helper;

use Joomla\Component\Finder\Administrator\Indexer\Query;
use Joomla\Component\Finder\Site\Helper\FinderHelper;
use Joomla\String\StringHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FinderHelperTest extends TestCase
{
    #[DataProvider('snippetMatches')]
    public function testFindSnippetMatch(string $description, array $included, ?string $expected): void
    {
        $query = $this->createStub(Query::class);

        foreach ($included as $matches) {
            $query->included[] = (object) ['matches' => array_fill_keys($matches, [1])];
        }

        $query->excluded[] = (object) ['matches' => ['excluded' => [2]]];
        $match             = FinderHelper::findSnippetMatch($description, $query);

        if ($expected === null) {
            $this->assertNull($match);

            return;
        }

        $this->assertNotNull($match);
        $this->assertSame($expected, StringHelper::substr($description, $match[0], $match[1]));
    }

    public static function snippetMatches(): iterable
    {
        yield 'later whole word' => ['Discover and discouraged precede DISC.', [['disc']], 'DISC'];
        yield 'initial match' => ['DISC first, then discover.', [['disc']], 'DISC'];
        yield 'indexed variant' => ['Discover how the discs work.', [['disc', 'discs']], 'discs'];
        yield 'separate terms in reverse order' => ['This MODEL is a sample with DISC.', [['disc'], ['model']], 'MODEL'];
        yield 'quoted phrase remains one match' => ['DISC alone, then DISC is here.', [['disc is']], 'DISC is'];
        yield 'phrase cannot span other words' => ['DISC by itself is not a phrase.', [['disc is']], null];
        yield 'phrase across whitespace' => ["Here is a DISC\nis label.", [['disc is']], "DISC\nis"];
        yield 'Unicode character offset' => ['Супермодель, затем МОДЕЛЬ.', [['модель']], 'МОДЕЛЬ'];
        yield 'combining mark is part of word' => ["Cafe\u{0301} only.", [['cafe']], null];
        yield 'numeric word boundaries' => ['DISC2 is not DISC.', [['disc']], 'DISC'];
        yield 'punctuation and numeric match' => ['Year 2026, not 202.', [['202']], '202'];
        yield 'excluded term only' => ['This excluded result has no positive term in its description.', [['disc']], null];
        yield 'no included matches' => ['No query term.', [], null];
        yield 'markup attribute is not displayed' => ['<a href="/disc">Discover</a> then DISC.', [['disc']], 'DISC'];
        yield 'skip hyphenated suffix' => ['A dry-dock, then DOCK.', [['dock']], 'DOCK'];
        yield 'skip hyphenated prefix' => ['Dock-yard comes before DOCK.', [['dock']], 'DOCK'];
        yield 'skip repeated hyphen' => ['Dry--dock appears before DOCK.', [['dock']], 'DOCK'];
        yield 'full hyphenated term' => ['A dry-dock, then a dock.', [['dry-dock']], 'dry-dock'];
        yield 'quoted word' => ['A "DOCK" sign.', [['dock']], 'DOCK'];
        yield 'leading hyphen used as punctuation' => ['-DOCK at the start.', [['dock']], 'DOCK'];
        yield 'apostrophe inside a word' => ["O\u{2019}Connor before CONNOR.", [['connor']], 'CONNOR'];
        yield 'indexed apostrophe normalization' => ["An O\u{2019}Connor biography.", [["o'connor"]], "O\u{2019}Connor"];
        yield 'skip part of a decimal' => ['314.15 is different.', [['15']], null];
        yield 'keep full decimal' => ['The value 314.15 is recorded.', [['314.15']], '314.15'];
        yield 'alphabetic punctuation separates words' => ['Use dry.dock in the label.', [['dock']], 'dock'];
        yield 'do not start quoted phrase inside a compound' => ['A dry-dock manual, then a DOCK MANUAL.', [['dock manual']], 'DOCK MANUAL'];
        yield 'do not end quoted phrase inside a compound' => ['A dry dock-yard, then a DRY DOCK.', [['dry dock']], 'DRY DOCK'];
        yield 'mixed alphanumeric separators: number after letter' => ['Room bay.12, then BAY.', [['bay']], 'BAY'];
        yield 'mixed alphanumeric separators: letter after number' => ['Room 12+bay, then BAY.', [['bay']], 'BAY'];
        yield 'whole mixed alphanumeric term' => ['Room bay,12 is open.', [['bay,12']], 'bay,12'];
        yield 'number must not match within mixed term' => ['Room 12.bay is open.', [['12']], null];
        yield 'literal regex punctuation' => ['Use A+B after AAAAB.', [['a+b']], 'A+B'];
    }
}
