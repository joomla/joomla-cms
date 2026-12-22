<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  com_users
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Component\Users\Site\Model;

\defined('_JEXEC') or die;

require_once JPATH_ROOT . '/components/com_users/src/Model/RegistrationModel.php';

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Component\Users\Site\Model\RegistrationModel;
use Joomla\Database\DatabaseInterface;
use Joomla\Tests\Unit\UnitTestCase;

/**
 * Test class for the registration form data of \Joomla\Component\Users\Site\Model\RegistrationModel
 *
 * @since  __DEPLOY_VERSION__
 */
class RegistrationModelTest extends UnitTestCase
{
    private $savedApplication;
    private $savedMultilanguage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->savedApplication   = Factory::$application;
        $this->savedMultilanguage = Multilanguage::$enabled;

        $language = $this->createStub(Language::class);
        $language->method('getTag')->willReturn('en-GB');

        $app = $this->createStub(CMSApplication::class);
        $app->method('getLanguage')->willReturn($language);

        Factory::$application   = $app;
        Multilanguage::$enabled = true;
    }

    protected function tearDown(): void
    {
        Factory::$application   = $this->savedApplication;
        Multilanguage::$enabled = $this->savedMultilanguage;

        parent::tearDown();
    }

    private function modelWithData(\stdClass $data): RegistrationModel
    {
        return new class (['dbo' => $this->createStub(DatabaseInterface::class)], $this->createStub(MVCFactoryInterface::class), $data) extends RegistrationModel {
            private \stdClass $fakeData;

            public function __construct($config, $factory, \stdClass $data)
            {
                parent::__construct($config, $factory);
                $this->fakeData = $data;
            }

            public function getData()
            {
                return $this->fakeData;
            }

            protected function preprocessData($context, &$data, $group = 'content')
            {
            }

            public function callLoadFormData()
            {
                return $this->loadFormData();
            }
        };
    }

    public function testPreselectsActiveLanguageInParamsGroup()
    {
        $model = $this->modelWithData(new \stdClass());
        $data  = $model->callLoadFormData();

        $this->assertSame('en-GB', $data->params->language);
    }

    public function testKeepsLanguageAlreadyChosenByUser()
    {
        $stored                   = new \stdClass();
        $stored->params           = new \stdClass();
        $stored->params->language = 'cs-CZ';

        $model = $this->modelWithData($stored);
        $data  = $model->callLoadFormData();

        $this->assertSame('cs-CZ', $data->params->language);
    }
}
