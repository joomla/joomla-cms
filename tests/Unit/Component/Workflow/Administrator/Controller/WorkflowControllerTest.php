<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Workflow
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Component\Workflow\Administrator\Controller;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\User\User;
use Joomla\Component\Workflow\Administrator\Controller\StageController;
use Joomla\Component\Workflow\Administrator\Controller\TransitionController;
use Joomla\Component\Workflow\Administrator\Controller\WorkflowController;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for the add and edit permission checks of the workflow controllers
 *
 * The request extension is com_content in every case, while the workflow the
 * record belongs to is a com_users workflow. Permission on com_content assets
 * (including the component asset a non-existent com_content.workflow asset
 * would fall back to) must not grant access.
 *
 * @package     Joomla.UnitTest
 * @subpackage  Workflow
 * @since       6.2.1
 */
class WorkflowControllerTest extends UnitTestCase
{
    /**
     * Data provider for testAllowAddAndEdit
     *
     * @return  array
     *
     * @since   6.2.1
     */
    public static function allowAddAndEditProvider(): array
    {
        return [
            'workflow edit with permission on the request extension only' => [
                WorkflowController::class, 'edit', ['com_content', 'com_content.workflow.5'], false,
            ],
            'workflow edit with permission on the workflow extension' => [
                WorkflowController::class, 'edit', ['com_users.workflow.5'], true,
            ],
            'workflow create for another extension with permission on the request extension only' => [
                WorkflowController::class, 'add', ['com_content'], false,
            ],
            'workflow create for another extension with permission on that extension' => [
                WorkflowController::class, 'add', ['com_users'], true,
            ],
            'stage edit with permission on the request extension only' => [
                StageController::class, 'edit', ['com_content', 'com_content.stage.9'], false,
            ],
            'stage edit with permission on the workflow extension' => [
                StageController::class, 'edit', ['com_users.stage.9'], true,
            ],
            'stage create in another workflow with permission on the request extension only' => [
                StageController::class, 'add', ['com_content', 'com_content.workflow.7'], false,
            ],
            'stage create in another workflow with permission on that workflow' => [
                StageController::class, 'add', ['com_users.workflow.7'], true,
            ],
            'transition edit with permission on the request extension only' => [
                TransitionController::class, 'edit', ['com_content', 'com_content.transition.9'], false,
            ],
            'transition edit with permission on the workflow extension' => [
                TransitionController::class, 'edit', ['com_users.transition.9'], true,
            ],
            'transition create in another workflow with permission on the request extension only' => [
                TransitionController::class, 'add', ['com_content', 'com_content.workflow.7'], false,
            ],
            'transition create in another workflow with permission on that workflow' => [
                TransitionController::class, 'add', ['com_users.workflow.7'], true,
            ],
        ];
    }

    /**
     * Tests that the checks authorise against the extension of the record or
     * target workflow, not the extension in the request
     *
     * @param   string  $class     The controller class
     * @param   string  $check     The check to run, add or edit
     * @param   array   $allowed   The asset names the user is authorised on
     * @param   bool    $expected  The expected result
     *
     * @return  void
     *
     * @since   6.2.1
     */
    #[TestDox('add and edit checks use the extension of the record: $_dataName')]
    #[DataProvider('allowAddAndEditProvider')]
    public function testAllowAddAndEdit(string $class, string $check, array $allowed, bool $expected): void
    {
        $controller = $this->createController($class, $allowed);

        if ($check === 'add') {
            $data = $class === WorkflowController::class ? ['extension' => 'com_users.user'] : [];
            $this->assertSame($expected, $controller->runAllowAdd($data));
        } else {
            $id = $class === WorkflowController::class ? 5 : 9;
            $this->assertSame($expected, $controller->runAllowEdit(['id' => $id]));
        }
    }

    /**
     * Creates the controller without the constructor, with the request
     * extension set to com_content and a com_users workflow (id 7, or id 5
     * for the workflow controller) behind the models
     *
     * @param   string  $class    The controller class
     * @param   array   $allowed  The asset names the user is authorised on
     *
     * @return  object
     *
     * @since   6.2.1
     */
    private function createController(string $class, array $allowed): object
    {
        $workflow = (object) [
            'id'         => $class === WorkflowController::class ? 5 : 7,
            'extension'  => 'com_users.user',
            'created_by' => 1,
        ];

        $record = (object) [
            'id'          => 9,
            'workflow_id' => 7,
            'extension'   => 'com_users.user',
            'created_by'  => 1,
        ];

        $models = [
            ''         => new class ($class === WorkflowController::class ? $workflow : $record) {
                public function __construct(private object $item)
                {
                }

                public function getItem($pk = null): object
                {
                    return $this->item;
                }
            },
            'Workflow' => new class ($workflow) {
                public function __construct(private object $item)
                {
                }

                public function getItem($pk = null): object
                {
                    return $this->item;
                }
            },
        ];

        if ($class === WorkflowController::class) {
            $controller = new class ($models) extends WorkflowController {
                public function __construct(public array $models)
                {
                }

                public function getModel($name = '', $prefix = '', $config = ['ignore_request' => true])
                {
                    return $this->models[$name];
                }

                public function runAllowAdd($data)
                {
                    return $this->allowAdd($data);
                }

                public function runAllowEdit($data)
                {
                    return $this->allowEdit($data);
                }
            };
        } elseif ($class === StageController::class) {
            $controller = new class ($models) extends StageController {
                public function __construct(public array $models)
                {
                }

                public function getModel($name = '', $prefix = '', $config = ['ignore_request' => true])
                {
                    return $this->models[$name];
                }

                public function runAllowAdd($data)
                {
                    return $this->allowAdd($data);
                }

                public function runAllowEdit($data)
                {
                    return $this->allowEdit($data);
                }
            };
        } else {
            $controller = new class ($models) extends TransitionController {
                public function __construct(public array $models)
                {
                }

                public function getModel($name = '', $prefix = '', $config = ['ignore_request' => true])
                {
                    return $this->models[$name];
                }

                public function runAllowAdd($data)
                {
                    return $this->allowAdd($data);
                }

                public function runAllowEdit($data)
                {
                    return $this->allowEdit($data);
                }
            };
        }

        $user = $this->createStub(User::class);
        $user->method('authorise')->willReturnCallback(
            static fn ($action, $asset) => \in_array($asset, $allowed, true)
        );

        $app = $this->createStub(CMSApplicationInterface::class);
        $app->method('getIdentity')->willReturn($user);

        (new \ReflectionProperty(BaseController::class, 'app'))->setValue($controller, $app);
        (new \ReflectionProperty($class, 'extension'))->setValue($controller, 'com_content');

        if ($class !== WorkflowController::class) {
            (new \ReflectionProperty($class, 'workflowId'))->setValue($controller, 7);
        }

        return $controller;
    }
}
