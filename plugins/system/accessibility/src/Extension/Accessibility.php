<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  System.accessibility
 *
 * @copyright   (C) 2020 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Plugin\System\Accessibility\Extension;

use Joomla\CMS\Event\Application\BeforeCompileHeadEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\SubscriberInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * System plugin to add additional accessibility features to the administrator interface.
 *
 * @since  4.0.0
 */
final class Accessibility extends CMSPlugin implements SubscriberInterface
{
    /**
     * Returns an array of events this subscriber will listen to.
     *
     * @return array
     *
     * @since   5.3.0
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onBeforeCompileHead' => 'onBeforeCompileHead',
        ];
    }

    /**
     * Add the javascript for the accessibility menu
     *
     * @param  BeforeCompileHeadEvent $event  The event object
     *
     * @return  void
     *
     * @since   4.0.0
     */
    public function onBeforeCompileHead(BeforeCompileHeadEvent $event): void
    {
        $section = $this->params->get('section', 'administrator');
        $app     = $event->getApplication();

        if ($section !== 'both' && $app->isClient($section) !== true) {
            return;
        }

        // Get the document object.
        $document = $event->getDocument();

        if ($document->getType() !== 'html') {
            return;
        }

        // Are we in a modal?
        if ($app->getInput()->get('tmpl', '', 'cmd') === 'component') {
            return;
        }

        // Load language file.
        $this->loadLanguage();

        $language  = $app->getLanguage();

        // Determine if it is an LTR or RTL language
        $direction = $language->isRtl() ? 'right' : 'left';

        // Detect the current active language
        $lang = $language->getTag();

        /**
        * Add strings for translations in Javascript.
        * Reference  https://ranbuch.github.io/accessibility/
        */
        $document->addScriptOptions(
            'accessibility-options',
            [
                'labels' => [
                    'menuTitle'           => $language->_('PLG_SYSTEM_ACCESSIBILITY_MENU_TITLE'),
                    'increaseText'        => $language->_('PLG_SYSTEM_ACCESSIBILITY_INCREASE_TEXT'),
                    'decreaseText'        => $language->_('PLG_SYSTEM_ACCESSIBILITY_DECREASE_TEXT'),
                    'increaseTextSpacing' => $language->_('PLG_SYSTEM_ACCESSIBILITY_INCREASE_SPACING'),
                    'decreaseTextSpacing' => $language->_('PLG_SYSTEM_ACCESSIBILITY_DECREASE_SPACING'),
                    'invertColors'        => $language->_('PLG_SYSTEM_ACCESSIBILITY_INVERT_COLORS'),
                    'grayHues'            => $language->_('PLG_SYSTEM_ACCESSIBILITY_GREY'),
                    'underlineLinks'      => $language->_('PLG_SYSTEM_ACCESSIBILITY_UNDERLINE'),
                    'bigCursor'           => $language->_('PLG_SYSTEM_ACCESSIBILITY_CURSOR'),
                    'readingGuide'        => $language->_('PLG_SYSTEM_ACCESSIBILITY_READING'),
                    'textToSpeech'        => $language->_('PLG_SYSTEM_ACCESSIBILITY_TTS'),
                    'speechToText'        => $language->_('PLG_SYSTEM_ACCESSIBILITY_STT'),
                    'resetTitle'          => $language->_('PLG_SYSTEM_ACCESSIBILITY_RESET'),
                    'closeTitle'          => $language->_('PLG_SYSTEM_ACCESSIBILITY_CLOSE'),
                ],
                'icon' => [
                    'position' => [
                        $direction => [
                            'size'  => '0',
                            'units' => 'px',
                        ],
                    ],
                    'useEmojis' => $this->params->get('useEmojis', 'true') === 'true',
                ],
                'hotkeys' => [
                    'enabled'    => true,
                    'helpTitles' => true,
                ],
                'textToSpeechLang' => [$lang],
                'speechToTextLang' => [$lang],
            ]
        );

        // The icons of the script: emoji and name in the Google Material Font
        $icons = [
            'increaseText'        => ['🔼', 'zoom_in'],
            'decreaseText'        => ['🔽', 'zoom_out'],
            'increaseTextSpacing' => ['🔼', 'unfold_more'],
            'decreaseTextSpacing' => ['🔽', 'unfold_less'],
            'invertColors'        => ['🎆', 'invert_colors'],
            'grayHues'            => ['🌫️', 'format_color_reset'],
            'underlineLinks'      => ['💯', 'format_underlined'],
            'readingGuide'        => ['↔️', 'border_horizontal'],
            'textToSpeech'        => ['⏺️', 'record_voice_over'],
            'speechToText'        => ['🎤', 'mic'],
        ];
        $css = '';

        // Set the same icons with an empty alternative text to hide them from assistive technology
        foreach ($icons as $action => [$emoji, $name]) {
            $item = ' ul li[data-access-action="' . $action . '"]::before';
            $css .= 'div._access-menu' . $item . ' {content: "' . $emoji . '" / "";}'
                . 'div._access-menu:has(.material-icons)' . $item . ' {content: "' . $name . '" / "";}';
        }

        $document->getWebAssetManager()
            ->useScript('accessibility')
            ->addInlineStyle($css, ['name' => 'inline.plg.system.accessibility'])
            ->addInlineScript(
                'window.addEventListener("load", function() {'
                . 'new Accessibility(Joomla.getOptions("accessibility-options") || {});'
                . '});',
                ['name' => 'inline.plg.system.accessibility'],
                ['type' => 'module'],
                ['accessibility']
            );
    }
}
