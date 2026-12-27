<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Config
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Component\Config\Administrator\Model;

use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Component\Config\Administrator\Model\ComponentModel;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\Dispatcher;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for ComponentModel
 *
 * @package     Joomla.UnitTest
 * @subpackage  Config
 * @since       6.2.0
 */
class ComponentModelTest extends UnitTestCase
{
    #[TestDox('Save rejects an extension record that is not the authorised component')]
    public function testSaveRejectsMismatchedExtensionRecord()
    {
        $row               = new \stdClass();
        $row->extension_id = 123;
        $row->type         = 'component';
        $row->element      = 'com_users';
        $row->params       = '{}';

        $db = $this->createStub(DatabaseInterface::class);
        $db->method('createQuery')->willReturn($this->getQueryStub($db));
        $db->method('setQuery')->willReturn($db);
        $db->method('loadObject')->willReturn($row);
        $db->method('loadObjectList')->willReturn([]);

        $model = new ComponentModel(['dbo' => $db], $this->createStub(MVCFactoryInterface::class));
        $model->setDispatcher(new Dispatcher());

        $this->expectException(\RuntimeException::class);

        $model->save(['id' => 123, 'option' => 'com_content']);
    }

    #[TestDox('Save rejects a record when no authorised component is named')]
    public function testSaveRejectsMissingOption()
    {
        $db = $this->createStub(DatabaseInterface::class);

        $model = new ComponentModel(['dbo' => $db], $this->createStub(MVCFactoryInterface::class));
        $model->setDispatcher(new Dispatcher());

        $this->expectException(\RuntimeException::class);

        $model->save(['id' => 123]);
    }
}
