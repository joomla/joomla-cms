<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_admin
 *
 * @copyright   (C) 2011 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * @phpcs:disable PSR1.Classes.ClassDeclaration.MissingNamespace
 */

use Joomla\CMS\Extension\ExtensionHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Table\Asset;
use Joomla\Database\ParameterType;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;

\defined('_JEXEC') or die;

/**
 * Script file of Joomla CMS
 *
 * @since  1.6.4
 */
class JoomlaInstallerScript
{
    /**
     * The Joomla Version we are updating from
     *
     * @var    string
     * @since  3.7
     */
    protected $fromVersion = null;

    /**
     * Callback for collecting errors. Like function(string $context, \Throwable $error){};
     *
     * @var callable
     *
     * @since  4.4.0
     */
    protected $errorCollector;

    /**
     * Set the callback for collecting errors.
     *
     * @param   callable  $callback  The callback Like function(string $context, \Throwable $error){};
     *
     * @return  void
     *
     * @since  4.4.0
     */
    public function setErrorCollector(callable $callback)
    {
        $this->errorCollector = $callback;
    }

    /**
     * Collect errors.
     *
     * @param  string      $context  A context/place where error happened
     * @param  \Throwable  $error    The error that occurred
     *
     * @return  void
     *
     * @since  4.4.0
     */
    protected function collectError(string $context, \Throwable $error)
    {
        // The errorCollector are required
        // However when someone already running the script manually the code may fail.
        if ($this->errorCollector) {
            \call_user_func($this->errorCollector, $context, $error);
        } else {
            Log::add($error->getMessage(), Log::ERROR, 'Update');
        }
    }

    /**
     * Function to act prior to installation process begins
     *
     * @param   string     $action     Which action is happening (install|uninstall|discover_install|update)
     * @param   Installer  $installer  The class calling this method
     *
     * @return  boolean  True on success
     *
     * @since   3.7.0
     */
    public function preflight($action, $installer)
    {
        if ($action === 'update') {
            // Get the version we are updating from
            if (!empty($installer->extension->manifest_cache)) {
                $manifestValues = json_decode($installer->extension->manifest_cache, true);

                if (\array_key_exists('version', $manifestValues)) {
                    $this->fromVersion = $manifestValues['version'];

                    return true;
                }
            }

            return false;
        }

        return true;
    }

    /**
     * Method to update Joomla!
     *
     * @param   Installer  $installer  The class calling this method
     *
     * @return  void
     */
    public function update($installer)
    {
        // Uninstall extensions before removing their files and folders
        try {
            Log::add(Text::_('COM_JOOMLAUPDATE_UPDATE_LOG_UNINSTALL_EXTENSIONS'), Log::INFO, 'Update');
            $this->uninstallExtensions();
        } catch (\Throwable $e) {
            $this->collectError('uninstallExtensions', $e);
        }

        // Remove old files
        try {
            Log::add(Text::_('COM_JOOMLAUPDATE_UPDATE_LOG_DELETE_FILES'), Log::INFO, 'Update');
            $this->deleteUnexistingFiles();
        } catch (\Throwable $e) {
            $this->collectError('deleteUnexistingFiles', $e);
        }

        // Further update
        try {
            $this->updateManifestCaches();
            $this->updateDatabase();
            $this->updateAssets($installer);
            $this->clearStatsCache();
        } catch (\Throwable $e) {
            $this->collectError('Further update', $e);
        }

        // Clean cache
        try {
            $this->cleanJoomlaCache();
        } catch (\Throwable $e) {
            $this->collectError('cleanJoomlaCache', $e);
        }
    }

    /**
     * Method to clear our stats plugin cache to ensure we get fresh data on Joomla Update
     *
     * @return  void
     *
     * @since   3.5
     */
    protected function clearStatsCache()
    {
        $db = Factory::getDbo();

        try {
            // Get the params for the stats plugin
            $params = $db->setQuery(
                $db->createQuery()
                    ->select($db->quoteName('params'))
                    ->from($db->quoteName('#__extensions'))
                    ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                    ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
                    ->where($db->quoteName('element') . ' = ' . $db->quote('stats'))
            )->loadResult();
        } catch (Exception $e) {
            $this->collectError(__METHOD__, $e);

            return;
        }

        $params = json_decode($params, true);

        // Reset the last run parameter
        if (isset($params['lastrun'])) {
            $params['lastrun'] = '';
        }

        $params = json_encode($params);

        $query = $db->createQuery()
            ->update($db->quoteName('#__extensions'))
            ->set($db->quoteName('params') . ' = ' . $db->quote($params))
            ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
            ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('stats'));

        try {
            $db->setQuery($query)->execute();
        } catch (Exception $e) {
            $this->collectError(__METHOD__, $e);

            return;
        }
    }

    /**
     * Method to update Database
     *
     * @return  void
     */
    protected function updateDatabase()
    {
        if (Factory::getDbo()->getServerType() === 'mysql') {
            $this->updateDatabaseMysql();
        }
    }

    /**
     * Method to update MySQL Database
     *
     * @return  void
     */
    protected function updateDatabaseMysql()
    {
        $db = Factory::getDbo();

        $db->setQuery('SHOW ENGINES');

        try {
            $results = $db->loadObjectList();
        } catch (Exception $e) {
            $this->collectError(__METHOD__, $e);

            return;
        }

        foreach ($results as $result) {
            if ($result->Support != 'DEFAULT') {
                continue;
            }

            $db->setQuery('ALTER TABLE #__update_sites_extensions ENGINE = ' . $result->Engine);

            try {
                $db->execute();
            } catch (Exception $e) {
                $this->collectError(__METHOD__, $e);

                return;
            }

            break;
        }
    }

    /**
     * Uninstall extensions and optionally migrate their parameters when
     * updating from a version older than 7.0.0.
     *
     * @return  void
     *
     * @since   5.0.0
     */
    protected function uninstallExtensions()
    {
        // Don't uninstall extensions when not updating from a version older than 7.0.0
        if (empty($this->fromVersion) || version_compare($this->fromVersion, '7.0.0', 'ge')) {
            return true;
        }

        $extensions = [
            /**
             * Define here the extensions to be uninstalled and optionally migrated on update.
             * For each extension, specify an associative array with following elements (key => value):
             * 'type'         => Field `type` in the `#__extensions` table
             * 'element'      => Field `element` in the `#__extensions` table
             * 'folder'       => Field `folder` in the `#__extensions` table
             * 'client_id'    => Field `client_id` in the `#__extensions` table
             * 'pre_function' => Name of an optional migration function to be called before
             *                   uninstalling, `null` if not used.
             * Examples:
             * ['type' => 'plugin', 'element' => 'demotasks', 'folder' => 'task', 'client_id' => 0, 'pre_function' => null],
             * ['type' => 'plugin', 'element' => 'compat', 'folder' => 'system', 'client_id' => 0, 'pre_function' => 'migrateCompatPlugin'],
             */
            // Uninstall the old joomla 6 compatibility plugin
            ['type' => 'plugin', 'element' => 'compat6', 'folder' => 'behaviour', 'client_id' => 0, 'pre_function' => null],
        ];

        $db = Factory::getDbo();

        foreach ($extensions as $extension) {
            $row = $db->setQuery(
                $db->createQuery()
                    ->select('*')
                    ->from($db->quoteName('#__extensions'))
                    ->where($db->quoteName('type') . ' = ' . $db->quote($extension['type']))
                    ->where($db->quoteName('element') . ' = ' . $db->quote($extension['element']))
                    ->where($db->quoteName('folder') . ' = ' . $db->quote($extension['folder']))
                    ->where($db->quoteName('client_id') . ' = ' . $db->quote($extension['client_id']))
            )->loadObject();

            // Skip migrating and uninstalling if the extension doesn't exist
            if (!$row) {
                continue;
            }

            // If there is a function for migration to be called before uninstalling, call it
            if ($extension['pre_function'] && method_exists($this, $extension['pre_function'])) {
                $this->{$extension['pre_function']}($row);
            }

            try {
                $db->transactionStart();

                // Unlock and unprotect the plugin so we can uninstall it
                $db->setQuery(
                    $db->createQuery()
                        ->update($db->quoteName('#__extensions'))
                        ->set($db->quoteName('locked') . ' = 0')
                        ->set($db->quoteName('protected') . ' = 0')
                        ->where($db->quoteName('extension_id') . ' = :extension_id')
                        ->bind(':extension_id', $row->extension_id, ParameterType::INTEGER)
                )->execute();

                // Uninstall the plugin
                $installer = new Installer();
                $installer->setDatabase($db);
                $installer->uninstall($extension['type'], $row->extension_id);

                $db->transactionCommit();
            } catch (\Exception $e) {
                $db->transactionRollback();
                throw $e;
            }
        }
    }

    /**
     * Update the manifest caches
     *
     * @return  void
     */
    protected function updateManifestCaches()
    {
        $extensions = ExtensionHelper::getCoreExtensions();

        // Attempt to refresh manifest caches
        $db    = Factory::getDbo();
        $query = $db->createQuery()
            ->select('*')
            ->from('#__extensions');

        foreach ($extensions as $extension) {
            $query->where(
                'type=' . $db->quote($extension[0])
                . ' AND element=' . $db->quote($extension[1])
                . ' AND folder=' . $db->quote($extension[2])
                . ' AND client_id=' . $extension[3],
                'OR'
            );
        }

        $db->setQuery($query);

        try {
            $extensions = $db->loadObjectList();
        } catch (Exception $e) {
            $this->collectError(__METHOD__, $e);

            return;
        }

        $installer = new Installer();
        $installer->setDatabase($db);

        foreach ($extensions as $extension) {
            if (!$installer->refreshManifestCache($extension->extension_id)) {
                $this->collectError(
                    __METHOD__,
                    new \Exception(\sprintf(
                        'Error on updating manifest cache: (type, element, folder, client) = (%s, %s, %s, %s)',
                        $extension->type,
                        $extension->element,
                        $extension->name,
                        $extension->client_id
                    ))
                );
            }
        }
    }

    /**
     * Delete files that should not exist
     *
     * @param bool  $dryRun          If set to true, will not actually delete files, but just report their status for use in CLI
     * @param bool  $suppressOutput   Set to true to suppress echoing any errors, and just return the $status array
     *
     * @return  array
     */
    public function deleteUnexistingFiles($dryRun = false, $suppressOutput = false)
    {
        $status = [
            'files_exist'     => [],
            'folders_exist'   => [],
            'files_deleted'   => [],
            'folders_deleted' => [],
            'files_errors'    => [],
            'folders_errors'  => [],
        ];

        $files = [
            // From 6.x to 7.0
            '/administrator/components/com_actionlogs/src/Field/LogcreatorField.php',
            '/administrator/components/com_admin/sql/updates/mysql/6.0.0-2024-08-11.sql',
            '/administrator/components/com_admin/sql/updates/mysql/6.0.0-2025-03-25.sql',
            '/administrator/components/com_admin/sql/updates/mysql/6.0.0-2025-05-20.sql',
            '/administrator/components/com_admin/sql/updates/mysql/6.0.0-2025-08-02.sql',
            '/administrator/components/com_admin/sql/updates/mysql/6.0.0-2025-08-16.sql',
            '/administrator/components/com_admin/sql/updates/mysql/6.0.0-2025-08-17.sql',
            '/administrator/components/com_admin/sql/updates/mysql/6.0.0-2025-09-05.sql',
            '/administrator/components/com_admin/sql/updates/mysql/6.0.0-2025-09-16.sql',
            '/administrator/components/com_admin/sql/updates/mysql/6.0.0-2025-09-17.sql',
            '/administrator/components/com_admin/sql/updates/mysql/6.0.0-2025-09-23.sql',
            '/administrator/components/com_admin/sql/updates/mysql/6.0.0-2025-09-26.sql',
            '/administrator/components/com_admin/sql/updates/mysql/6.0.0-2025-10-11.sql',
            '/administrator/components/com_admin/sql/updates/mysql/6.0.1-2025-10-29.sql',
            '/administrator/components/com_admin/sql/updates/mysql/6.1.0-2025-10-30.sql',
            '/administrator/components/com_admin/sql/updates/mysql/6.1.0-2025-11-29.sql',
            '/administrator/components/com_admin/sql/updates/mysql/6.1.0-2026-01-29.sql',
            '/administrator/components/com_admin/sql/updates/mysql/6.1.0-2026-02-06.sql',
            '/administrator/components/com_admin/sql/updates/mysql/6.1.0-2026-03-07.sql',
            '/administrator/components/com_admin/sql/updates/mysql/6.1.0-2026-03-10.sql',
            '/administrator/components/com_admin/sql/updates/mysql/6.1.0-2026-03-13.sql',
            '/administrator/components/com_admin/sql/updates/mysql/6.1.4-2026-08-27.sql',
            '/administrator/components/com_admin/sql/updates/mysql/6.2.0-2026-07-21.sql',
            '/administrator/components/com_admin/sql/updates/mysql/6.2.0-2026-08-05.sql',
            '/administrator/components/com_admin/sql/updates/mysql/6.2.0-2026-08-09.sql',
            '/administrator/components/com_admin/sql/updates/mysql/6.2.0-2026-08-10.sql',
            '/administrator/components/com_admin/sql/updates/mysql/6.2.0-2026-09-15.sql',
            '/administrator/components/com_admin/sql/updates/mysql/6.2.1-2026-10-22.sql',
            '/administrator/components/com_admin/sql/updates/mysql/6.2.1-2026-11-07.sql',
            '/administrator/components/com_admin/sql/updates/mysql/6.2.1-2026-11-13.sql',
            '/administrator/components/com_admin/sql/updates/mysql/6.3.0-2026-11-06.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.0.0-2024-08-11.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.0.0-2025-03-25.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.0.0-2025-05-20.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.0.0-2025-08-02.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.0.0-2025-08-16.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.0.0-2025-08-17.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.0.0-2025-09-05.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.0.0-2025-09-16.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.0.0-2025-09-17.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.0.0-2025-09-23.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.0.0-2025-09-26.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.0.0-2025-10-10.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.0.0-2025-10-11.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.0.1-2025-10-29.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.1.0-2025-10-30.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.1.0-2025-11-29.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.1.0-2026-01-29.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.1.0-2026-02-06.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.1.0-2026-03-07.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.1.0-2026-03-10.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.1.0-2026-03-13.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.1.4-2026-08-27.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.2.0-2026-07-21.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.2.0-2026-08-05.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.2.0-2026-08-09.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.2.0-2026-08-10.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.2.0-2026-09-15.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.2.1-2026-10-22.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.2.1-2026-11-07.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.2.1-2026-11-13.sql',
            '/administrator/components/com_admin/sql/updates/postgresql/6.3.0-2026-11-06.sql',
            '/administrator/components/com_banners/helpers/banners.php',
            '/administrator/components/com_categories/helpers/categories.php',
            '/administrator/components/com_contact/helpers/contact.php',
            '/administrator/components/com_content/helpers/content.php',
            '/administrator/components/com_contenthistory/helpers/contenthistory.php',
            '/administrator/components/com_fields/helpers/fields.php',
            '/administrator/components/com_finder/helpers/language.php',
            '/administrator/components/com_installer/helpers/installer.php',
            '/administrator/components/com_menus/helpers/menus.php',
            '/administrator/components/com_modules/helpers/modules.php',
            '/administrator/components/com_newsfeeds/helpers/newsfeeds.php',
            '/administrator/components/com_plugins/helpers/plugins.php',
            '/administrator/components/com_redirect/helpers/redirect.php',
            '/administrator/components/com_templates/helpers/template.php',
            '/administrator/components/com_templates/helpers/templates.php',
            '/administrator/components/com_users/helpers/debug.php',
            '/administrator/components/com_users/helpers/users.php',
            '/components/com_banners/src/Helper/BannerHelper.php',
            '/components/com_contact/helpers/route.php',
            '/components/com_content/helpers/icon.php',
            '/components/com_finder/helpers/route.php',
            '/components/com_newsfeeds/helpers/route.php',
            '/components/com_tags/helpers/route.php',
            '/layouts/joomla/content/icons/create.php',
            '/layouts/joomla/form/field/radiobasic.php',
            '/layouts/joomla/html/batch/user.php',
            '/libraries/phpass/PasswordHash.php',
            '/libraries/src/Authentication/Password/PHPassHandler.php',
            '/libraries/src/Crypt/Cipher/CryptoCipher.php',
            '/libraries/src/Crypt/Cipher/SodiumCipher.php',
            '/libraries/src/Crypt/Crypt.php',
            '/libraries/src/Encrypt/AES/Mcrypt.php',
            '/libraries/src/Form/Field/RadiobasicField.php',
            '/plugins/editors/tinymce/src/Field/UploaddirsField.php',
        ];

        $folders = [
            // From 6.x to 7.0
            '/libraries/src/Crypt/Cipher',
            '/libraries/src/Crypt',
            '/libraries/phpass',
            '/components/com_tags/helpers',
            '/components/com_newsfeeds/helpers',
            '/components/com_finder/helpers',
            '/components/com_content/helpers',
            '/components/com_contact/helpers',
            '/components/com_banners/src/Helper',
            '/administrator/components/com_users/helpers',
            '/administrator/components/com_templates/helpers',
            '/administrator/components/com_redirect/helpers',
            '/administrator/components/com_plugins/helpers',
            '/administrator/components/com_newsfeeds/helpers',
            '/administrator/components/com_modules/helpers',
            '/administrator/components/com_menus/helpers',
            '/administrator/components/com_installer/helpers',
            '/administrator/components/com_finder/helpers',
            '/administrator/components/com_fields/helpers',
            '/administrator/components/com_contenthistory/helpers',
            '/administrator/components/com_content/helpers',
            '/administrator/components/com_contact/helpers',
            '/administrator/components/com_categories/helpers',
            '/administrator/components/com_banners/helpers',
        ];

        $status['files_checked']   = $files;
        $status['folders_checked'] = $folders;

        foreach ($files as $file) {
            if (is_file(JPATH_ROOT . $file)) {
                $status['files_exist'][] = $file;

                if ($dryRun === false) {
                    if (File::delete(JPATH_ROOT . $file)) {
                        $status['files_deleted'][] = $file;
                    } else {
                        $status['files_errors'][] = \sprintf('Error on deleting file or folder %s', $file);
                    }
                }
            }
        }

        foreach ($folders as $folder) {
            if (is_dir(JPATH_ROOT . $folder)) {
                $status['folders_exist'][] = $folder;

                if ($dryRun === false) {
                    if (Folder::delete(JPATH_ROOT . $folder)) {
                        $status['folders_deleted'][] = $folder;
                    } else {
                        $status['folders_errors'][] = \sprintf('Error on deleting file or folder %s', $folder);
                    }
                }
            }
        }

        $this->fixFilenameCasing();

        if ($suppressOutput === false && \count($status['folders_errors'])) {
            echo implode('<br>', $status['folders_errors']);
        }

        if ($suppressOutput === false && \count($status['files_errors'])) {
            echo implode('<br>', $status['files_errors']);
        }

        return $status;
    }

    /**
     * Method to create assets for newly installed components
     *
     * @param   Installer  $installer  The class calling this method
     *
     * @return  boolean
     *
     * @since   3.2
     */
    public function updateAssets($installer)
    {
        // List all components added since 7.0
        $newComponents = [
            // Components to be added here
        ];

        foreach ($newComponents as $component) {
            $asset = new Asset(Factory::getDbo());

            if ($asset->loadByName($component)) {
                continue;
            }

            $asset->name      = $component;
            $asset->parent_id = 1;
            $asset->rules     = '{}';
            $asset->title     = $component;
            $asset->setLocation(1, 'last-child');

            if (!$asset->store()) {
                $this->collectError(__METHOD__, new \Exception($asset->getError(true)));

                // Install failed, roll back changes
                $installer->abort(Text::sprintf('JLIB_INSTALLER_ABORT_COMP_INSTALL_ROLLBACK', $asset->getError(true)));

                return false;
            }
        }

        return true;
    }

    /**
     * This method clean the Joomla Cache using the method `clean` from the com_cache model
     *
     * @return  void
     *
     * @since   3.5.1
     */
    private function cleanJoomlaCache()
    {
        /** @var \Joomla\Component\Cache\Administrator\Model\CacheModel $model */
        $model = Factory::getApplication()->bootComponent('com_cache')->getMVCFactory()
            ->createModel('Cache', 'Administrator', ['ignore_request' => true]);

        // Clean frontend cache
        $model->clean();

        // Clean admin cache
        $model->setState('client_id', 1);
        $model->clean();
    }

    /**
     * Called after any type of action
     *
     * @param   string     $action     Which action is happening (install|uninstall|discover_install|update)
     * @param   Installer  $installer  The class calling this method
     *
     * @return  boolean  True on success
     *
     * @since   4.0.0
     */
    public function postflight($action, $installer)
    {
        if ($action !== 'update') {
            return true;
        }

        if (empty($this->fromVersion) || version_compare($this->fromVersion, '7.0.0', 'ge')) {
            return true;
        }

        // Add here code which shall be executed only when updating from an older version than 7.0.0

        // Refresh versionable assets cache.
        Factory::getApplication()->flushAssets();

        return true;
    }

    /**
     * Renames or removes incorrectly cased files.
     *
     * @return  void
     *
     * @since   3.9.25
     */
    protected function fixFilenameCasing()
    {
        $files = [
            // From 6.x to 7.0
        ];

        foreach ($files as $old => $expected) {
            $oldRealpath = realpath(JPATH_ROOT . $old);

            // On Unix without incorrectly cased file.
            if ($oldRealpath === false) {
                continue;
            }

            $oldBasename      = basename($oldRealpath);
            $newRealpath      = realpath(JPATH_ROOT . $expected);
            $newBasename      = basename($newRealpath);
            $expectedBasename = basename($expected);

            // On Windows or Unix with only the incorrectly cased file.
            if ($newBasename !== $expectedBasename) {
                // Rename the file.
                File::move(JPATH_ROOT . $old, JPATH_ROOT . $old . '.tmp');
                File::move(JPATH_ROOT . $old . '.tmp', JPATH_ROOT . $expected);

                continue;
            }

            // There might still be an incorrectly cased file on other OS than Windows.
            if ($oldBasename === basename($old)) {
                // Check if case-insensitive file system, eg on OSX.
                if (fileinode($oldRealpath) === fileinode($newRealpath)) {
                    // Check deeper because even realpath or glob might not return the actual case.
                    if (!\in_array($expectedBasename, scandir(\dirname($newRealpath)))) {
                        // Rename the file.
                        File::move(JPATH_ROOT . $old, JPATH_ROOT . $old . '.tmp');
                        File::move(JPATH_ROOT . $old . '.tmp', JPATH_ROOT . $expected);
                    }
                } else {
                    // On Unix with both files: Delete the incorrectly cased file.
                    if (is_file(JPATH_ROOT . $old)) {
                        File::delete(JPATH_ROOT . $old);
                    }
                }
            }
        }
    }
}
