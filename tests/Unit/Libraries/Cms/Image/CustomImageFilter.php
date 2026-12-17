<?php

/**
 * @copyright  (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Image;

use Joomla\CMS\Image\ImageFilter;

/**
 * Image filter outside of the core namespace, used to test loading filters by class name.
 *
 * @since  __DEPLOY_VERSION__
 */
class CustomImageFilter extends ImageFilter
{
    /**
     * Method to apply a filter to an image resource.
     *
     * @param   array  $options  An array of options for the filter.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function execute(array $options = [])
    {
        imagefilter($this->handle, IMG_FILTER_NEGATE);
    }
}
