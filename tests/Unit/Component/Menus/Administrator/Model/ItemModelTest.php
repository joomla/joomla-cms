<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  com_menus
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Component\Menus\Administrator\Model;

use Joomla\CMS\User\User;
use Joomla\Component\Menus\Administrator\Model\ItemModel;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\Dispatcher;
use Joomla\Tests\Unit\UnitTestCase;

/**
 * Test class for the com_menus administrator ItemModel
 *
 * Menu type 2 ("secret") is denied for editing, menu type 3 ("public") is not. Menu items have no
 * asset of their own, so the permissions are read from the asset of the menu type.
 *
 * @package     Joomla.UnitTest
 * @subpackage  com_menus
 * @since       __DEPLOY_VERSION__
 */
class ItemModelTest extends UnitTestCase
{
    /**
     * Tests that moving an item out of a menu type the user cannot edit is refused
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testBatchMoveRefusesItemOfMenuTypeTheUserCannotEdit(): void
    {
        $model = $this->createModel();

        $this->assertFalse($model->runBatchMove('public.0', [10]));
        $this->assertSame([], $model->stored);
    }

    /**
     * Tests that moving an item of the administrator menu is refused
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testBatchMoveRefusesItemOfAdministratorMenu(): void
    {
        $model = $this->createModel();

        $this->assertFalse($model->runBatchMove('public.0', [11]));
        $this->assertSame([], $model->stored);
    }

    /**
     * Tests that an item can still be moved inside a menu type the user can edit
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testBatchMoveOfItemOfEditableMenuType(): void
    {
        $model = $this->createModel();

        $this->assertTrue($model->runBatchMove('public.0', [12]));
        $this->assertSame([12], $model->stored);
    }

    /**
     * Tests that the context of an item is the asset of its menu type
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testBatchMenuContextsAreTheMenuTypeAssets(): void
    {
        $contexts = $this->createModel()->runGetBatchMenuContexts([10, 12, 99], [10 => 'com_menus.item.10', 12 => 'com_menus.item.12']);

        $this->assertSame([10 => 'com_menus.menu.2', 12 => 'com_menus.menu.3'], $contexts);
    }

    /**
     * Tests that a batch with an item of the administrator menu is rejected before any command runs
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testBatchRejectsItemOfAdministratorMenu(): void
    {
        $this->assertFalse($this->createModel()->batch(['access' => 3], [11], []));
    }

    /**
     * Tests that the access level of an item of a menu type the user cannot edit is not changed
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testBatchAccessRefusesItemOfMenuTypeTheUserCannotEdit(): void
    {
        $model    = $this->createModel();
        $contexts = $model->runGetBatchMenuContexts([10], [10 => 'com_menus.item.10']);

        $this->assertFalse($model->runBatchAccess(3, [10], $contexts));
        $this->assertSame([], $model->stored);
    }

    /**
     * Tests that the language of an item of a menu type the user cannot edit is not changed
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testBatchLanguageRefusesItemOfMenuTypeTheUserCannotEdit(): void
    {
        $model    = $this->createModel();
        $contexts = $model->runGetBatchMenuContexts([10], [10 => 'com_menus.item.10']);

        $this->assertFalse($model->runBatchLanguage('en-GB', [10], $contexts));
        $this->assertSame([], $model->stored);
    }

    /**
     * Tests that the access level of an item of a menu type the user can edit can still be changed
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testBatchAccessOfItemOfEditableMenuType(): void
    {
        $model    = $this->createModel();
        $contexts = $model->runGetBatchMenuContexts([12], [12 => 'com_menus.item.12']);

        $this->assertTrue($model->runBatchAccess(3, [12], $contexts));
        $this->assertSame([12], $model->stored);
    }

    /**
     * Creates an item model for a user who may edit and create everywhere except in menu type 2
     *
     * @return  ItemModel
     *
     * @since   __DEPLOY_VERSION__
     */
    private function createModel(): ItemModel
    {
        // The asset of a menu type exists, the one of a menu item does not and falls back to the component
        $user = $this->createStub(User::class);
        $user->method('authorise')->willReturnCallback(
            static fn ($action, $asset) => !($asset === 'com_menus.menu.2' && \in_array($action, ['core.edit', 'core.create'], true))
        );

        // Skip the constructor and the state population, they need the application
        $model = new class () extends ItemModel {
            public array $rows = [
                10 => 'secret',
                11 => 'main',
                12 => 'public',
            ];

            public array $stored = [];

            public function __construct()
            {
            }

            public function getTable($name = '', $prefix = '', $options = [])
            {
                $model = $this;

                return new class ($model) {
                    public $id;
                    public $menutype;
                    public $parent_id;
                    public $access;
                    public $language;

                    public function __construct(private object $model)
                    {
                    }

                    public function reset(): void
                    {
                    }

                    public function load($pk): bool
                    {
                        if (!isset($this->model->rows[$pk])) {
                            return false;
                        }

                        $this->id       = $pk;
                        $this->menutype = $this->model->rows[$pk];

                        return true;
                    }

                    public function setLocation($parentId, $position): void
                    {
                    }

                    public function check(): bool
                    {
                        return true;
                    }

                    public function store(): bool
                    {
                        $this->model->stored[] = $this->id;

                        return true;
                    }

                    public function rebuildPath(): bool
                    {
                        return true;
                    }

                    public function getError(): string
                    {
                        return '';
                    }
                };
            }

            protected function populateState()
            {
            }

            protected function getMenuType($menutype)
            {
                return (object) ['id' => ['secret' => 2, 'public' => 3][$menutype] ?? 0];
            }

            public function initBatch()
            {
                $this->batchSet           = true;
                $this->event_before_batch = 'onBatchBefore';
                $this->user               = $this->getCurrentUser();
                $this->table              = $this->getTable();
            }

            public function cleanCache($group = null, $clientId = 0)
            {
            }

            public function runBatchMove($value, array $pks)
            {
                return $this->batchMove($value, $pks, []);
            }

            public function runBatchAccess($value, array $pks, array $contexts)
            {
                return $this->batchAccess($value, $pks, $contexts);
            }

            public function runBatchLanguage($value, array $pks, array $contexts)
            {
                return $this->batchLanguage($value, $pks, $contexts);
            }

            public function runGetBatchMenuContexts(array $pks, array $contexts)
            {
                return $this->getBatchMenuContexts($pks, $contexts);
            }
        };

        $model->setCurrentUser($user);

        // A move to another menu type reads the children of the item, which is not what the tests are about
        $db = $this->createStub(DatabaseInterface::class);
        $db->method('quoteName')->willReturnArgument(0);
        $db->method('getQuery')->willReturn($this->getQueryStub($db));
        $db->method('loadColumn')->willReturn([]);
        $model->setDatabase($db);
        $model->setDispatcher(new Dispatcher());

        return $model;
    }
}
