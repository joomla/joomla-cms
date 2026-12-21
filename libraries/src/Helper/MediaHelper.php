<?php

/**
 * Joomla! Content Management System
 *
 * @copyright  (C) 2013 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\CMS\Helper;

use enshrined\svgSanitize\Sanitizer;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Filter\InputFilter;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Language\Transliterate;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Filesystem\File;
use Joomla\Registry\Registry;

\defined('_JEXEC') or die;

/**
 * Media helper class
 *
 * @since  3.2
 */
class MediaHelper
{
    /**
     * A special list of blocked executable extensions, skipping executables that are
     * typically executable in the webserver context as those are fetched from
     * Joomla\CMS\Filter\InputFilter
     *
     * @var    string[]
     * @since  4.0.0
     */
    public const EXECUTABLES = [
        'js', 'exe', 'dll', 'go', 'ade', 'adp', 'bat', 'chm', 'cmd', 'com', 'cpl', 'hta',
        'ins', 'isp', 'jse', 'lib', 'mde', 'msc', 'msp', 'mst', 'pif', 'scr', 'sct', 'shb',
        'sys', 'vb', 'vbe', 'vbs', 'vxd', 'wsc', 'wsf', 'wsh', 'html', 'htm', 'msi',
    ];

    /**
     * Checks if the file is an image
     *
     * @param   string  $fileName  The filename
     *
     * @return  boolean
     *
     * @since   3.2
     */
    public static function isImage($fileName)
    {
        static $imageTypes = 'xcf|odg|gif|jpg|jpeg|png|bmp|webp|avif';

        return (bool) preg_match("/\.(?:$imageTypes)$/i", $fileName);
    }

    /**
     * Gets the file extension for purposed of using an icon
     *
     * @param   string  $fileName  The filename
     *
     * @return  string  File extension to determine icon
     *
     * @since   3.2
     */
    public static function getTypeIcon($fileName)
    {
        return strtolower(substr($fileName, strrpos($fileName, '.') + 1));
    }

    /**
     * Get the Mime type
     *
     * @param   string   $file     The link to the file to be checked
     * @param   boolean  $isImage  True if the passed file is an image else false
     *
     * @return  mixed    the mime type detected false on error
     *
     * @since   3.7.2
     */
    public static function getMimeType($file, $isImage = false)
    {
        // If we can't detect anything mime is false
        $mime = false;

        try {
            if ($isImage && \function_exists('exif_imagetype') && filesize($file) > 12) {
                $mime = image_type_to_mime_type(exif_imagetype($file));
            } elseif ($isImage && \function_exists('getimagesize') && filesize($file) > 12) {
                $imagesize = getimagesize($file);
                $mime      = $imagesize['mime'] ?? false;
            } elseif (\function_exists('mime_content_type')) {
                // We have mime magic.
                $mime = mime_content_type($file);
            } elseif (\function_exists('finfo_open')) {
                // We have fileinfo
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime  = finfo_file($finfo, $file);
                finfo_close($finfo);
            }
        } catch (\Exception) {
            // If we have any kind of error here => false;
            return false;
        }

        // If we can't detect the mime try it again
        if ($mime === 'application/octet-stream' && $isImage === true) {
            $mime = static::getMimeType($file, false);
        }

        if (
            ($mime === 'application/octet-stream' || $mime === 'image/svg' || $mime === 'image/svg+xml')
            && !$isImage && strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'svg' && self::isValidSvg($file, false)
        ) {
            return 'image/svg+xml';
        }

        // We have a mime here
        return $mime;
    }

    /**
     * Checks the Mime type
     *
     * @param   string  $mime       The mime to be checked
     * @param   string  $component  The optional name for the component storing the parameters
     *
     * @return  boolean  true if mime type checking is disabled or it passes the checks else false
     *
     * @since   3.7
     */
    private function checkMimeType($mime, $component = 'com_media'): bool
    {
        $params = ComponentHelper::getParams($component);

        if ($params->get('check_mime', 1)) {
            $allowedMime = $params->get(
                'upload_mime',
                'image/jpeg,image/gif,image/png,image/bmp,image/webp,image/avif,application/msword,' .
                    'application/excel,application/pdf,application/powerpoint,text/plain,application/x-zip'
            );

            // Get the mime type configuration
            $allowedMime = array_map('trim', explode(',', str_replace('\\', '', $allowedMime)));

            // Mime should be available and in the allowed list
            return !empty($mime) && \in_array($mime, $allowedMime);
        }

        // We don't check mime at all or it passes the checks
        return true;
    }

    /**
     * Checks the file extension
     *
     * @param   string  $extension  The extension to be checked
     * @param   string  $component  The optional name for the component storing the parameters
     *
     * @return  boolean  true if it passes the checks else false
     *
     * @since   4.0.0
     *
     * @deprecated  6.2.1 will be removed in 8.0
     *              Only the given extension is checked, executable extensions buried in the
     *              file name (e.g. "image.php.gif") are not detected.
     *              Use MediaHelper::checkFileName() with the full file name instead.
     */
    public static function checkFileExtension($extension, $component = 'com_media', $allowedExecutables = []): bool
    {
        $params = ComponentHelper::getParams($component);

        // Media file names should never have executable extensions buried in them.
        $executables = array_merge(self::EXECUTABLES, InputFilter::FORBIDDEN_FILE_EXTENSIONS);

        // Remove allowed executables from array
        if (\count($allowedExecutables)) {
            $executables = array_diff($executables, $allowedExecutables);
        }

        if (\in_array($extension, $executables, true)) {
            return false;
        }

        $allowable = array_map('trim', explode(',', $params->get('restrict_uploads_extensions', 'bmp,gif,jpg,jpeg,png,webp,avif,ico,mp3,m4a,mp4a,ogg,mp4,mp4v,mpeg,mov,odg,odp,ods,odt,pdf,ppt,txt,xcf,xls,csv')));
        $ignored   = array_map('trim', explode(',', $params->get('ignore_extensions', '')));

        if ($extension === '' || (!\in_array($extension, $allowable, true) && !\in_array($extension, $ignored, true))) {
            return false;
        }

        // We don't check mime at all or it passes the checks
        return true;
    }

    /**
     * Checks whether the file name is allowed for media files: no dot-separated extension segment
     * may be a blocked executable extension (e.g. "image.php.gif"), and the final extension must
     * be one of the allowed or ignored extensions of the component.
     *
     * @param   string    $fileName            The file name (basename) to check
     * @param   string    $component           The optional name for the component storing the parameters
     * @param   string[]  $allowedExecutables  Array of executable file types that shall be allowed
     *
     * @return  boolean  true if it passes the checks else false
     *
     * @since   6.2.1
     */
    public static function checkFileName(string $fileName, string $component = 'com_media', array $allowedExecutables = []): bool
    {
        $filetypes = explode('.', $fileName);

        if (\count($filetypes) < 2) {
            // There seems to be no extension
            return false;
        }

        // Drop the name part, only the extension segments are relevant
        array_shift($filetypes);

        // Ensure lowercase extensions
        $filetypes = array_map('strtolower', $filetypes);

        // Media file names should never have executable extensions buried in them.
        $executables = array_merge(self::EXECUTABLES, InputFilter::FORBIDDEN_FILE_EXTENSIONS);

        // Remove allowed executables from array
        if (\count($allowedExecutables)) {
            $executables = array_diff($executables, $allowedExecutables);
        }

        if (!empty(array_intersect($filetypes, $executables))) {
            return false;
        }

        $extension = array_pop($filetypes);

        $params    = ComponentHelper::getParams($component);
        $allowable = array_map('trim', explode(',', $params->get('restrict_uploads_extensions', 'bmp,gif,jpg,jpeg,png,webp,avif,ico,mp3,m4a,mp4a,ogg,mp4,mp4v,mpeg,mov,odg,odp,ods,odt,pdf,ppt,txt,xcf,xls,csv')));
        $ignored   = array_map('trim', explode(',', $params->get('ignore_extensions', '')));

        return $extension !== '' && (\in_array($extension, $allowable, true) || \in_array($extension, $ignored, true));
    }

    /**
     * Makes the name of an uploaded file safe, for example "My Holiday Photo 2025.JPG" becomes
     * "My Holiday Photo 2025.jpg", or "my-holiday-photo-2025.jpg" with the URL-Friendly file name format.
     *
     * Sanitizing always happens: characters which are unsafe in a file name and path parts are removed,
     * white space and dots are collapsed, the name never starts or ends with a space or a dot and the extension
     * is lower case ASCII. The Media Manager options only decide how the name looks:
     *
     * - File Name Format "original" keeps spaces, capitals, hyphens and underscores, "url" uses lower case, joins
     *   words with hyphens and never starts or ends with a separator.
     * - Unicode File Names keeps letters and numbers of any script, otherwise the name is transliterated to ASCII.
     *
     * A name which is too long for the file system is shortened.
     * The result is stable: sanitizing a sanitized name returns the same name.
     *
     * @param   string     $fileName  The file name (basename) to sanitize
     * @param   ?Registry  $params    The Media Manager parameters, null to load the com_media parameters
     *
     * @return  string  The sanitized file name, never empty
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function sanitizeFileName(string $fileName, ?Registry $params = null): string
    {
        $params ??= ComponentHelper::getParams('com_media');

        $urlFriendly   = $params->get('filename_format', 'original') === 'url';
        $transliterate = !(bool) $params->get('unicode_filenames', 0);

        // Drop invalid byte sequences and use the composed form, uploads from macOS use the decomposed form
        $fileName = mb_convert_encoding($fileName, 'UTF-8', 'UTF-8');

        if (class_exists(\Normalizer::class)) {
            $fileName = \Normalizer::normalize($fileName, \Normalizer::FORM_C) ?: $fileName;
        }

        // Split the name and the extension, the extension is always lower case ASCII. A leading dot is not an extension.
        $dot       = strrpos($fileName, '.');
        $hasDot    = $dot !== false && $dot > 0;
        $name      = $hasDot ? substr($fileName, 0, $dot) : $fileName;
        $extension = $hasDot ? strtolower((string) preg_replace('/[^A-Za-z0-9]/', '', substr($fileName, $dot + 1))) : '';

        if ($transliterate) {
            $name = self::transliterateFileName($name);
        }

        // Words are separated by a single space, or by a hyphen in the URL-friendly format (underscores count as spaces)
        $separator = $urlFriendly ? '-' : ' ';
        $name      = (string) preg_replace($urlFriendly ? '/[\s_]+/u' : '/\s+/u', $separator, $name);

        // Remove everything except letters, marks and numbers (ASCII only when transliterating) and separators
        $allowed = $transliterate ? 'A-Za-z0-9' : '\p{L}\p{M}\p{N}';
        $name    = (string) preg_replace('/[^' . $allowed . '\-_. ]/u', '', $name);

        if ($urlFriendly) {
            $name = mb_strtolower($name, 'UTF-8');
        }

        // Collapse repeated separators and never start or end with a space or a dot, a leading dot would hide the file.
        // Hyphens and underscores at the start or end are only removed in the URL-friendly format.
        $name = (string) preg_replace(['/\.{2,}/', '/' . preg_quote($separator, '/') . '{2,}/'], ['.', $separator], $name);
        $trim = $urlFriendly ? '-_. ' : '. ';
        $name = trim($name, $trim);

        // File systems limit a name to 255 bytes, this never cuts through a multibyte character
        $maxLength = 255 - ($extension !== '' ? \strlen($extension) + 1 : 0);

        if ($maxLength > 0 && \strlen($name) > $maxLength) {
            $name = rtrim(mb_strcut($name, 0, $maxLength, 'UTF-8'), $trim);
        }

        // Use a generated name when only separators are left
        if (trim($name, '-_. ') === '') {
            $name = 'file-' . bin2hex(random_bytes(4));
        }

        return $extension !== '' ? $name . '.' . $extension : $name;
    }

    /**
     * Converts a file name to ASCII. The PHP intl extension is used first when available, as File::makeSafe()
     * did before, so names stay the same as before and don't depend on the language of the user.
     * Only characters intl couldn't convert go to the Joomla transliteration of Latin characters
     * and then to a transliterator provided by the active language.
     * Characters which can't be converted are left in place, the caller removes them.
     *
     * @param   string  $value  The value to transliterate
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function transliterateFileName(string $value): string
    {
        if (\function_exists('transliterator_transliterate')) {
            $value = transliterator_transliterate('Any-Latin; Latin-ASCII', $value) ?: $value;
        }

        if (!preg_match('/[^\x00-\x7F]/', $value)) {
            return $value;
        }

        $value = Transliterate::utf8_latin_to_ascii($value);

        if (!preg_match('/[^\x00-\x7F]/', $value)) {
            return $value;
        }

        try {
            $transliterator = Factory::getApplication()->getLanguage()->getTransliterator();
        } catch (\Exception) {
            $transliterator = null;
        }

        if (\is_callable($transliterator)) {
            $value = (string) \call_user_func($transliterator, $value);
        }

        return $value;
    }

    /**
     * Checks if the file can be uploaded
     *
     * @param   array     $file                File information
     * @param   string    $component           The option name for the component storing the parameters
     * @param   string[]  $allowedExecutables  Array of executable file types that shall be allowed
     *
     * @return  boolean
     *
     * @since   3.2
     */
    public function canUpload($file, $component = 'com_media', $allowedExecutables = [])
    {
        $app    = Factory::getApplication();
        $params = ComponentHelper::getParams($component);

        if (empty($file['name'])) {
            $app->enqueueMessage(Text::_('JLIB_MEDIA_ERROR_UPLOAD_INPUT'), 'error');

            return false;
        }

        if ($file['name'] !== File::makeSafe($file['name'])) {
            $app->enqueueMessage(Text::_('JLIB_MEDIA_ERROR_WARNFILENAME'), 'error');

            return false;
        }

        $filetypes = explode('.', $file['name']);

        if (\count($filetypes) < 2) {
            // There seems to be no extension
            $app->enqueueMessage(Text::_('JLIB_MEDIA_ERROR_WARNFILETYPE'), 'error');

            return false;
        }

        // No executable extensions buried in the name and an allowed final extension
        if (!self::checkFileName($file['name'], $component, (array) $allowedExecutables)) {
            $app->enqueueMessage(Text::_('JLIB_MEDIA_ERROR_WARNFILETYPE'), 'error');

            return false;
        }

        // Also needed after the restrict_uploads block for the SVG check
        $filetype = strtolower(array_pop($filetypes));

        $maxSize = (int) ($params->get('upload_maxsize', 0) * 1024 * 1024);

        if ($maxSize > 0 && (int) $file['size'] > $maxSize) {
            $app->enqueueMessage(Text::_('JLIB_MEDIA_ERROR_WARNFILETOOLARGE'), 'error');

            return false;
        }

        // Scan the content for PHP code and phar stubs only, whatever the extension and the detected MIME type are
        if (!empty($file['tmp_name'])) {
            $scanOptions = [
                'shorttag_in_content'     => false,
                'fobidden_ext_in_content' => false,
                'forbidden_extensions'    => array_diff(InputFilter::FORBIDDEN_FILE_EXTENSIONS, (array) $allowedExecutables),
            ];

            $descriptor = [
                'name'     => $file['name'],
                'type'     => $file['type'] ?? '',
                'tmp_name' => $file['tmp_name'],
                'error'    => $file['error'] ?? 0,
                'size'     => $file['size'] ?? 0,
            ];

            if (!InputFilter::isSafeFile($descriptor, $scanOptions)) {
                $app->enqueueMessage(Text::_('JLIB_MEDIA_ERROR_WARNIEXSS'), 'error');

                return false;
            }
        }

        if ($params->get('restrict_uploads', 1)) {
            $ignored           = array_map('trim', explode(',', $params->get('ignore_extensions', '')));
            $allowedExtensions = array_map('trim', explode(',', $params->get('restrict_uploads_extensions', 'bmp,gif,jpg,jpeg,png,webp,avif,ico,mp3,m4a,mp4a,ogg,mp4,mp4v,mpeg,mov,odg,odp,ods,odt,pdf,png,ppt,txt,xcf,xls,csv')));

            if (\in_array($filetype, $allowedExtensions)) {
                // If tmp_name is empty, then the file was bigger than the PHP limit
                if (!empty($file['tmp_name'])) {
                    // Get the mime type this is an image file
                    $mime = static::getMimeType($file['tmp_name'], static::isImage($file['tmp_name']));

                    // Did we get anything useful?
                    if ($mime !== false) {
                        $result = $this->checkMimeType($mime, $component);

                        // If the mime type is not allowed we don't upload it and show the mime code error to the user
                        if ($result === false) {
                            $app->enqueueMessage(Text::sprintf('JLIB_MEDIA_ERROR_WARNINVALID_MIMETYPE', $mime), 'error');

                            return false;
                        }
                    } else {
                        // We can't detect the mime type so it looks like an invalid image
                        $app->enqueueMessage(Text::_('JLIB_MEDIA_ERROR_WARNINVALID_IMG'), 'error');

                        return false;
                    }
                } else {
                    $app->enqueueMessage(Text::_('JLIB_MEDIA_ERROR_WARNFILETOOLARGE'), 'error');

                    return false;
                }
            } elseif (!\in_array($filetype, $ignored)) {
                // Get the mime type this is not an image file
                $mime = static::getMimeType($file['tmp_name'], false);

                // Did we get anything useful?
                if ($mime !== false) {
                    $result = $this->checkMimeType($mime, $component);

                    // If the mime type is not allowed we don't upload it and show the mime code error to the user
                    if ($result === false) {
                        $app->enqueueMessage(Text::sprintf('JLIB_MEDIA_ERROR_WARNINVALID_MIMETYPE', $mime), 'error');

                        return false;
                    }
                } else {
                    // We can't detect the mime type so it looks like an invalid file
                    $app->enqueueMessage(Text::_('JLIB_MEDIA_ERROR_WARNINVALID_MIME'), 'error');

                    return false;
                }

                if (!Factory::getUser()->authorise('core.manage', $component)) {
                    $app->enqueueMessage(Text::_('JLIB_MEDIA_ERROR_WARNNOTADMIN'), 'error');

                    return false;
                }
            }
        }

        if ($filetype === 'svg') {
            return self::isValidSvg($file['tmp_name'], true);
        }

        return true;
    }

    /**
     * Calculate the size of a resized image
     *
     * @param   integer  $width   Image width
     * @param   integer  $height  Image height
     * @param   integer  $target  Target size
     *
     * @return  array  The new width and height
     *
     * @since   3.2
     */
    public static function imageResize($width, $height, $target)
    {
        /*
         * Takes the larger size of the width and height and applies the
         * formula accordingly. This is so this script will work
         * dynamically with any size image
         */
        if ($width > $height) {
            $percentage = ($target / $width);
        } else {
            $percentage = ($target / $height);
        }

        // Gets the new value and applies the percentage, then rounds the value
        $width  = round($width * $percentage);
        $height = round($height * $percentage);

        return [$width, $height];
    }

    /**
     * Counts the files and directories in a directory that are not php or html files.
     *
     * @param   string  $dir  Directory name
     *
     * @return  array  The number of media files and directories in the given directory
     *
     * @since   3.2
     */
    public function countFiles($dir)
    {
        $total_file = 0;
        $total_dir  = 0;

        if (is_dir($dir)) {
            $d = dir($dir);

            while (($entry = $d->read()) !== false) {
                if ($entry[0] !== '.' && !str_contains($entry, '.html') && !str_contains($entry, '.php') && is_file($dir . DIRECTORY_SEPARATOR . $entry)) {
                    $total_file++;
                }

                if ($entry[0] !== '.' && is_dir($dir . DIRECTORY_SEPARATOR . $entry)) {
                    $total_dir++;
                }
            }

            $d->close();
        }

        return [$total_file, $total_dir];
    }

    /**
     * Small helper function that properly converts any
     * configuration options to their byte representation.
     *
     * @param   string|integer  $val  The value to be converted to bytes.
     *
     * @return integer The calculated bytes value from the input.
     *
     * @since 3.3
     */
    public function toBytes($val)
    {
        switch ($val[\strlen($val) - 1]) {
            case 'M':
            case 'm':
                return (int) $val * 1048576;
            case 'K':
            case 'k':
                return (int) $val * 1024;
            case 'G':
            case 'g':
                return (int) $val * 1073741824;
            default:
                return $val;
        }
    }

    /**
     * Method to check if the given directory is a directory configured in FileSystem - Local plugin
     *
     * @param   string  $directory
     *
     * @return  boolean
     *
     * @since   4.0.0
     */
    public static function isValidLocalDirectory($directory)
    {
        $plugin = PluginHelper::getPlugin('filesystem', 'local');

        if ($plugin) {
            $params = new Registry($plugin->params);

            $directories = $params->get('directories', '[{"directory": "images"}]');

            // Do a check if default settings are not saved by user
            // If not initialize them manually
            if (\is_string($directories)) {
                $directories = json_decode($directories);
            }

            foreach ($directories as $directoryEntity) {
                if ($directoryEntity->directory === $directory) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Helper method get clean data for value stores in a Media form field by removing adapter information
     * from the value if available (in this case, the value will have this format:
     * images/headers/blue-flower.jpg#joomlaImage://local-images/headers/blue-flower.jpg?width=700&height=180)
     *
     * @param   string  $value
     *
     * @return  string
     *
     * @since   4.0.0
     */
    public static function getCleanMediaFieldValue($value)
    {
        if ($pos = strpos($value, '#')) {
            return substr($value, 0, $pos);
        }

        return $value;
    }

    /**
     * Check if a file is a valid SVG
     *
     * @param  string  $file
     * @param  bool    $shouldLogErrors
     *
     * @return  boolean
     *
     * @since   4.3.0
     */
    private static function isValidSvg($file, $shouldLogErrors = true): bool
    {
        $sanitizer = new Sanitizer();

        $isValid = $sanitizer->sanitize(file_get_contents($file));

        $svgErrors = $sanitizer->getXmlIssues();

        /**
         * We allow comments and temp fix for bugs in svg-sanitizer
         * https://github.com/darylldoyle/svg-sanitizer/issues/64
         * https://github.com/darylldoyle/svg-sanitizer/issues/63
         * https://github.com/darylldoyle/svg-sanitizer/pull/65
         * https://github.com/darylldoyle/svg-sanitizer/issues/82
         */
        foreach ($svgErrors as $i => $error) {
            if (
                ($error['message'] === 'Suspicious node \'#comment\'')
                || ($error['message'] === 'Suspicious attribute \'space\'')
                || ($error['message'] === 'Suspicious attribute \'enable-background\'')
                || ($error['message'] === 'Suspicious node \'svg\'')
            ) {
                unset($svgErrors[$i]);
            }
        }

        if ($isValid === false || \count($svgErrors)) {
            if ($shouldLogErrors) {
                $messages = [];

                foreach ($svgErrors as $error) {
                    $messages[] = Text::sprintf(
                        'JLIB_MEDIA_ERROR_SVG_ISSUE',
                        htmlspecialchars($error['message'] ?? Text::_('JLIB_MEDIA_ERROR_SVG_UNKNOWN'), ENT_QUOTES, 'UTF-8')
                    );
                }

                $messageText = Text::_('JLIB_MEDIA_ERROR_WARNIEXSS');

                if (!empty($messages)) {
                    $messageText .= '<br>' . implode('<br>', $messages);
                }

                Factory::getApplication()->enqueueMessage($messageText, 'error');
            }

            return false;
        }

        return true;
    }
}
