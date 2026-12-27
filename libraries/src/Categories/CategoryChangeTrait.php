<?php

/**
 * Joomla! Content Management System
 *
 * @copyright  (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\CMS\Categories;

use Joomla\CMS\Table\Table;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Trait for controllers of components which assign records to categories.
 *
 * The using class has to provide the application (`$this->app`) and the component name (`$this->option`), as
 * the MVC controllers do.
 *
 * @since  6.2.1
 */
trait CategoryChangeTrait
{
    /**
     * Method to get the id of the category given in the data.
     *
     * A category id is a non-negative integer, so only an integer or an integer string is accepted. Anything
     * else, such as "299.6", "300.0", "0.300e3", "300abc", a negative value or a value too large for an
     * integer, is refused instead of being converted: an integer cast truncates
     * "299.6" to category 299 for the permission check, but the database rounds it and stores the record in
     * category 300. The one exception is a category passed as text with the "#new#" prefix, which is how the
     * category field submits a category to be created on the fly; the model creates it, after checking the
     * create permission for the component, so there is no category to check here.
     *
     * @param   array  $data  The data to save, the target category is taken from the catid key.
     *
     * @return  integer|null  The category id, 0 if there is none or a new category is given as text, null if the
     *                        value is not an integer.
     *
     * @since   6.2.1
     */
    private function getTargetCategoryId(array $data): ?int
    {
        $catid = $data['catid'] ?? null;

        if ($catid === null || $catid === '') {
            return 0;
        }

        if (\is_int($catid)) {
            return $catid >= 0 ? $catid : null;
        }

        if (\is_string($catid)) {
            $value = trim($catid);

            if (preg_match('/^\+?\d+$/', $value)) {
                $digits = ltrim(ltrim($value, '+'), '0');

                if ($digits === '') {
                    return 0;
                }

                // A value which does not fit in an integer would be saturated by the cast, so the
                // category checked would not be the category submitted.
                $max = (string) PHP_INT_MAX;

                if (\strlen($digits) > \strlen($max) || (\strlen($digits) === \strlen($max) && strcmp($digits, $max) > 0)) {
                    return null;
                }

                return (int) $digits;
            }

            if (str_starts_with($value, '#new#')) {
                return 0;
            }
        }

        return null;
    }

    /**
     * Method to check if a new record may be created in the category given in the data.
     *
     * The create permission is checked in the target category. Nothing is checked if the data does not contain a
     * category id, or if a new category is given as text with the "#new#" prefix, which the model creates. A
     * category id which is not an integer is refused.
     *
     * @param   array  $data  The data to save, the target category is taken from the catid key.
     *
     * @return  boolean  True if a record may be created with the given category.
     *
     * @since   6.2.1
     */
    protected function allowCategoryAdd(array $data): bool
    {
        $catid = $this->getTargetCategoryId($data);

        if ($catid === null) {
            return false;
        }

        if (!$catid) {
            return true;
        }

        return $this->app->getIdentity()->authorise('core.create', $this->option . '.category.' . $catid);
    }

    /**
     * Method to check if a record may be saved with the category given in the data.
     *
     * Moving an existing record to another category requires the create permission in the target category. Nothing
     * is checked if the data does not contain a target category id or the category does not change. A new
     * record (no record id) is checked like in allowCategoryAdd(). A new category given as text with the "#new#"
     * prefix is not checked, it is created by the model. A category id which is not an integer is refused.
     *
     * @param   Table    $table     A table object of the record type, used to load the stored record.
     * @param   integer  $recordId  The id of the record that is saved.
     * @param   array    $data      The data to save, the target category is taken from the catid key.
     *
     * @return  boolean  True if the record may be saved with the given category.
     *
     * @since   6.2.1
     */
    protected function allowCategoryChange(Table $table, int $recordId, array $data): bool
    {
        if (!$recordId) {
            return $this->allowCategoryAdd($data);
        }

        $catid = $this->getTargetCategoryId($data);

        if ($catid === null) {
            return false;
        }

        if (!$catid || !$table->load($recordId) || (int) $table->catid === $catid) {
            return true;
        }

        return $this->app->getIdentity()->authorise('core.create', $this->option . '.category.' . $catid);
    }
}
