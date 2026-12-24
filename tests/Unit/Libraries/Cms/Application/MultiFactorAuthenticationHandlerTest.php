<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Application
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Application;

use Joomla\CMS\Application\MultiFactorAuthenticationHandler;
use Joomla\Input\Input;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Test class for MultiFactorAuthenticationHandler.
 *
 * @since  __DEPLOY_VERSION__
 */
#[CoversMethod(MultiFactorAuthenticationHandler::class, 'isMultiFactorAuthenticationPage')]
class MultiFactorAuthenticationHandlerTest extends UnitTestCase
{
    /**
     * Data provider for isMultiFactorAuthenticationPage().
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function getMfaPageCases(): array
    {
        return [
            'non com_users component' => [
                ['option' => 'com_content', 'view' => 'captive'],
                false,
                false,
            ],
            'captive view without task' => [
                ['option' => 'com_users', 'view' => 'captive'],
                true,
                true,
            ],
            'captive select before dispatch' => [
                ['option' => 'com_users', 'view' => 'captive', 'task' => 'captive.select'],
                true,
                true,
            ],
            'captive select after dispatch strips prefix' => [
                ['option' => 'com_users', 'view' => 'captive', 'task' => 'select'],
                true,
                true,
            ],
            'captive select after dispatch without view' => [
                ['option' => 'com_users', 'task' => 'select'],
                true,
                true,
            ],
            'captive validate before and after dispatch' => [
                ['option' => 'com_users', 'task' => 'validate'],
                true,
                true,
            ],
            'callback after dispatch' => [
                ['option' => 'com_users', 'task' => 'callback'],
                true,
                true,
            ],
            'methods view with display after dispatch' => [
                ['option' => 'com_users', 'view' => 'methods', 'task' => 'display'],
                true,
                true,
            ],
            'method edit after dispatch with onlyCaptive false' => [
                ['option' => 'com_users', 'view' => 'method', 'task' => 'edit'],
                false,
                true,
            ],
            'method edit after dispatch with onlyCaptive true' => [
                ['option' => 'com_users', 'view' => 'method', 'task' => 'edit'],
                true,
                false,
            ],
            'regular users view with display after dispatch' => [
                ['option' => 'com_users', 'view' => 'users', 'task' => 'display'],
                false,
                false,
            ],
            'regular user edit after dispatch' => [
                ['option' => 'com_users', 'view' => 'user', 'task' => 'edit'],
                false,
                false,
            ],
            'captive view with non-mfa task' => [
                ['option' => 'com_users', 'view' => 'captive', 'task' => 'user.edit'],
                false,
                false,
            ],
        ];
    }

    /**
     * Tests that isMultiFactorAuthenticationPage() matches both pre-dispatch and stripped post-dispatch MFA tasks.
     *
     * @param   array  $query        Input query data.
     * @param   bool   $onlyCaptive  Whether to match captive/methods pages only.
     * @param   bool   $expected     Expected match result.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('getMfaPageCases')]
    public function testIsMultiFactorAuthenticationPage(array $query, bool $onlyCaptive, bool $expected): void
    {
        $handler = new class ($query) {
            use MultiFactorAuthenticationHandler;

            public Input $input;

            public function __construct(array $data)
            {
                $this->input = new Input($data);
            }
        };

        $this->assertSame($expected, $handler->isMultiFactorAuthenticationPage($onlyCaptive));
    }
}
