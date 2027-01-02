<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  MVC
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\MVC\View;

use Joomla\CMS\MVC\View\CanDo;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for \Joomla\CMS\MVC\View\CanDo
 *
 * @package     Joomla.UnitTest
 * @subpackage  MVC
 * @since       __DEPLOY_VERSION__
 */
#[TestDox('A can do object')]
class CanDoTest extends UnitTestCase
{
    /**
     * Tests that a can do object treats a dotted key as a literal name.
     *
     * The separator is cleared, so "core.edit" is one key rather than a path into a nested value.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('treats a dotted key as one literal name')]
    public function testTreatsDottedKeysAsLiteral(): void
    {
        $this->assertSame(1, (new CanDo(['core.edit' => 1]))->get('core.edit'));
    }
}
