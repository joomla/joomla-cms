<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Users
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Component\Users\Administrator\Model;

use Joomla\Component\Users\Administrator\DataShape\MethodDescriptor;
use Joomla\Component\Users\Administrator\Model\MethodModel;
use Joomla\Tests\Unit\UnitTestCase;

/**
 * Test class for MethodModel
 *
 * @package     Joomla.UnitTest
 * @subpackage  Users
 * @since       __DEPLOY_VERSION__
 */
class MethodModelTest extends UnitTestCase
{
    /**
     * getMethod() returns an array for a Method an MFA plugin describes with a MethodDescriptor.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testGetMethodReturnsArrayForPluginMethod(): void
    {
        $model = $this->createModel();

        $method = $model->getMethod('totp');

        $this->assertIsArray($method);
        $this->assertSame('totp', $method['name']);
        $this->assertSame('Authenticator App', $method['display']);
    }

    /**
     * getMethod() keeps returning the backup codes array and the fallback for an unknown Method.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testGetMethodReturnsArraysForBackupCodesAndUnknownMethod(): void
    {
        $model = $this->createModel();

        $this->assertSame('Backup Codes', $model->getMethod('backupcodes')['display']);
        $this->assertSame(
            [
                'name'          => 'missing',
                'display'       => '',
                'shortinfo'     => '',
                'image'         => '',
                'canDisable'    => true,
                'allowMultiple' => true,
            ],
            $model->getMethod('missing')
        );
    }

    /**
     * Returns a MethodModel whose Method list is already populated, as populateMfaMethods() fills it.
     *
     * @return  MethodModel
     *
     * @since   __DEPLOY_VERSION__
     */
    private function createModel(): MethodModel
    {
        $model = (new \ReflectionClass(MethodModel::class))->newInstanceWithoutConstructor();

        $property = new \ReflectionProperty(MethodModel::class, 'mfaMethods');
        $property->setValue($model, [
            'totp'        => new MethodDescriptor(['name' => 'totp', 'display' => 'Authenticator App']),
            'backupcodes' => ['name' => 'backupcodes', 'display' => 'Backup Codes'],
        ]);

        return $model;
    }
}
