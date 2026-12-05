<?php

/**
 * Joomla! Content Management System
 *
 * @copyright  (C) 2019 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\CMS\Mail;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Event\Mail\BeforeRenderingMailTemplateEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\CMS\Layout\FileLayout;
use Joomla\CMS\Mail\Exception\MailDisabledException;
use Joomla\Component\Mails\Administrator\Helper\MailsHelper;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Path;
use Joomla\Registry\Registry;
use PHPMailer\PHPMailer\Exception as phpmailerException;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Email Templating Class
 *
 * @since  4.0.0
 */
class MailTemplate
{
    use DatabaseAwareTrait;

    /**
     * Mailer object to send the actual mail.
     *
     * @var    MailerInterface
     * @since  4.0.0
     */
    protected $mailer;

    /**
     * Identifier of the mail template.
     *
     * @var    string
     * @since  4.0.0
     */
    protected $template_id;

    /**
     * Language of the mail template.
     *
     * @var    string
     */
    protected $language;

    /**
     *
     * @var    string[]
     * @since  4.0.0
     */
    protected $data = [];

    /**
     *
     * @var    string[]
     * @since  5.1.0
     */
    protected $plain_data = [];

    /**
     *
     * @var    string[]
     * @since  5.1.3
     */
    protected $unsafe_tags = [];

    /**
     *
     * @var    \stdClass[]
     * @since  4.0.0
     */
    protected $attachments = [];

    /**
     * List of recipients of the email
     *
     * @var    \stdClass[]
     * @since  4.0.0
     */
    protected $recipients = [];

    /**
     * Reply To of the email
     *
     * @var    \stdClass
     * @since  4.0.0
     */
    protected $replyto;

    /**
     * Layout mailtemplate options of the email
     *
     * @var    string[]
     * @since  5.2.0
     */
    protected $layoutTemplateData = [];

    /**
     * The language factory
     *
     * @var    LanguageFactoryInterface
     * @since  6.2.0
     */
    protected LanguageFactoryInterface $languageFactory;

    /**
     * Constructor for the mail templating class
     *
     * @param   string                     $templateId       Id of the mail template.
     * @param   string                     $language         Language of the template to use.
     * @param   ?MailerInterface           $mailer           Mail object to send the mail with.
     * @param   ?LanguageFactoryInterface  $languageFactory  The language factory.
     * @param   ?DatabaseInterface         $db               The database.
     *
     * @since   4.0.0
     */
    public function __construct(
        $templateId,
        $language,
        ?MailerInterface $mailer = null,
        ?LanguageFactoryInterface $languageFactory = null,
        ?DatabaseInterface $db = null
    ) {
        $this->template_id = $templateId;
        $this->language    = $language;

        if ($mailer) {
            $this->mailer = $mailer;
        } else {
            @trigger_error('Mailer must be set, this will not be caught anymore in 8.0.', E_USER_DEPRECATED);
            $this->mailer = Factory::getMailer();
        }

        $this->setDatabase($db ?? Factory::getContainer()->get(DatabaseInterface::class));

        if ($db === null) {
            @trigger_error('Database must be set, this will not be caught anymore in 8.0.', E_USER_DEPRECATED);
        }

        if ($languageFactory) {
            $this->languageFactory = $languageFactory;
        } else {
            @trigger_error('Language factory must be set, this will not be caught anymore in 8.0.', E_USER_DEPRECATED);
            $this->languageFactory = Factory::getContainer()->get(LanguageFactoryInterface::class);
        }
    }

    /**
     * Add an attachment to the mail
     *
     * @param   string  $name  Filename of the attachment
     * @param   string  $file  Either a filepath or filecontent
     *
     * @return  void
     *
     * @since   4.0.0
     */
    public function addAttachment($name, $file)
    {
        $attachment          = new \stdClass();
        $attachment->name    = $name;
        $attachment->file    = $file;
        $this->attachments[] = $attachment;
    }

    /**
     * Adds recipients for this mail
     *
     * @param   string  $mail  Mail address of the recipient
     * @param   string  $name  Name of the recipient
     * @param   string  $type  How should the recipient receive the mail? ('to', 'cc', 'bcc')
     *
     * @return  void
     *
     * @since   4.0.0
     */
    public function addRecipient($mail, $name = null, $type = 'to')
    {
        $recipient          = new \stdClass();
        $recipient->mail    = $mail;
        $recipient->name    = $name ?? $mail;
        $recipient->type    = $type;
        $this->recipients[] = $recipient;
    }

    /**
     * Set reply to for this mail
     *
     * @param   string  $mail  Mail address to reply to
     * @param   string  $name  Name
     *
     * @return  void
     *
     * @since   4.0.0
     */
    public function setReplyTo($mail, $name = '')
    {
        $reply         = new \stdClass();
        $reply->mail   = $mail;
        $reply->name   = $name;
        $this->replyto = $reply;
    }

    /**
     * Add data to the html layout template
     *
     * @param   array  $data  Associative array of strings for the layout
     *
     * @return  void
     *
     * @since   5.2.0
     */
    public function addLayoutTemplateData($data)
    {
        $this->layoutTemplateData = array_merge($this->layoutTemplateData, $data);
    }

    /**
     * Add data to replace in the template
     *
     * @param   array  $data  Associative array of strings to replace
     * @param   bool   $plain Only use the data for plain-text emails.
     *
     * @return  void
     *
     * @since   4.0.0
     */
    public function addTemplateData($data, $plain = false)
    {
        if (!$plain) {
            $this->data = array_merge($this->data, $data);
        } else {
            $this->plain_data = array_merge($this->plain_data, $data);
        }
    }

    /**
     * Get the template data.
     *
     * @param   bool   $plain Data used for plain-text emails.
     *
     * @return array
     *
     * @since   6.1.0
     */
    public function getTemplateData($plain = false): array
    {
        return !$plain ? $this->data : $this->plain_data;
    }

    /**
     * Mark tags as unsafe to ensure escaping in HTML mails
     *
     * @param   array   $tags  Tag names
     *
     * @return  void
     *
     * @since   5.1.3
     */
    public function addUnsafeTags($tags)
    {
        $this->unsafe_tags = array_merge($this->unsafe_tags, array_map('strtoupper', $tags));
    }

    /**
     * Whether this mail is being sent as a test.
     *
     * @var    bool
     * @since  6.3.0
     */
    protected $isTest = false;

    /**
     * Configure the test recipient for this mail.
     *
     * @param   string  $recipient  The test recipient address.
     * @param   string  $name       The test recipient name.
     *
     * @return  void
     *
     * @since   6.3.0
     */
    public function sendTestTo(string $recipient, string $name = ''): void
    {
        if (!$this->mailer instanceof Mail) {
            throw new \\LogicException('Test emails require the Joomla mailer.');
        }

        $this->isTest = true;
        $this->recipients = [];

        $this->mailer->clearAllRecipients();
        $this->mailer->addRecipient($recipient, $name);
    }

    /**
     * Send the test email.
     *
     * @return  bool
     *
     * @since   6.3.0
     */
    public function sendTest(): bool
    {
        if (!$this->isTest) {
            throw new \\LogicException('A test recipient must be set before sending a test email.');
        }

        return $this->send();
    }

    /**
     * Whether this mail is being sent as a test.
     *
     * @var    bool
     * @since  6.3.0
     */
    protected $isTest = false;

    /**
     * Set the recipient for a test email.
     *
     * @param   string  $recipient  Recipient email address.
     * @param   string  $name       Recipient name.
     *
     * @return  void
     *
     * @since   6.3.0
     */
    public function sendTestTo(string $recipient, string $name = ''): void
    {
        $this->isTest = true;
        $this->recipients = [];
        $this->mailer->addRecipient($recipient, $name);
    }

    /**
     * Send the test email.
     *
     * @return  bool
     *
     * @since   6.3.0
     */
    public function sendTest(): bool
    {
        if (!$this->isTest) {
            throw new \\LogicException('A test recipient must be set before sending a test email.');
        }

        return $this->send();
    }

    /**
     * Render and send the mail
     *
     * @return  boolean  True on success
     *
     * @since   4.0.0
     * @throws  \Exception
     * @throws  MailDisabledException
     * @throws  phpmailerException
     */
    public function send()
    {
        $config = ComponentHelper::getParams('com_mails');

        $mail = $this->loadTemplate($this->template_id, $this->language);

        // If the Mail Template was not found in the db, we cannot send an email.
        if ($mail === null) {
            return false;
        }

        /** @var Registry $params */
        $params      = $mail->params;
        $app         = Factory::getApplication();
        $replyTo     = $app->get('replyto', '');
        $replyToName = $app->get('replytoname', '');

        $language = $app->getLanguage();
        if ($this->language && $this->language !== $language->getTag()) {
            $language = $this->languageFactory->createLanguage($this->language, $app->get('debug_lang'));
            MailsHelper::loadTranslationFiles($mail->extension, $language);
        }

        if ((int) $config->get('alternative_mailconfig', 0) === 1 && (int) $params->get('alternative_mailconfig', 0) === 1) {
            if ($this->mailer instanceof TransportConfigurableMailerInterface && $params->get('mailer') === 'smtp') {
                $smtpauth   = ($params->get('smtpauth', $app->get('smtpauth')) == 0) ? null : 1;
                // Host and credentials are never taken from the global configuration, they must not be sent to another host
                $smtpuser   = $params->get('smtpuser', '');
                $smtppass   = $params->get('smtppass', '');
                $smtphost   = $params->get('smtphost', '');
                $smtpsecure = $params->get('smtpsecure', $app->get('smtpsecure'));
                $smtpport   = $params->get('smtpport', $app->get('smtpport'));
                $this->mailer->useSmtp($smtpauth, $smtphost, $smtpuser, $smtppass, $smtpsecure, $smtpport);
            }

            if ($this->mailer instanceof TransportConfigurableMailerInterface && $params->get('mailer') === 'sendmail') {
                $this->mailer->useSendmail('joomla');
            }

            $mailfrom = $params->get('mailfrom', $app->get('mailfrom'));
            $fromname = $params->get('fromname', $app->get('fromname'));

            if (MailHelper::isEmailAddress($mailfrom)) {
                $this->mailer->setSender(MailHelper::cleanLine($mailfrom), MailHelper::cleanLine($fromname));
            }

            $replyTo     = $params->get('replyto', $replyTo);
            $replyToName = $params->get('replytoname', $replyToName);
        }

        $useLayout   = $config->get('disable_htmllayout', '1');

        if ((int) $config->get('alternative_mailconfig', 0) === 1) {
            $useLayout   = $params->get('disable_htmllayout', $useLayout);
        }

        $app->getDispatcher()->dispatch('onMailBeforeRendering', new BeforeRenderingMailTemplateEvent(
            'onMailBeforeRendering',
            ['templateId' => $this->template_id, 'subject' => $this]
        ));

        $subject = $this->replaceTags($language->_($mail->subject), $this->data);
        $this->mailer->setSubject($subject);

        $mailStyle = $config->get('mail_style', 'plaintext');

        // Use the plain-text replacement data, if specified.
        $plainData = $this->plain_data ?: $this->data;
        $plainBody = $this->replaceTags($language->_($mail->body), $plainData);
        $htmlBody  = $useLayout ? $language->_($mail->htmlbody) : $this->replaceTags($language->_($mail->htmlbody), $this->data, true);

        if ($mailStyle === 'plaintext' || $mailStyle === 'both') {
            // If the Plain template is empty try to convert the HTML template to a Plain text
            if (!$plainBody) {
                $plainBody = strip_tags(str_replace(['<br>', '<br />', '<br/>'], "\n", $this->replaceTags($htmlBody, $plainData)));
            }

            $this->mailer->setBody($plainBody);

            // Set alt body, use $mailer->Body directly because it was filtered by $mailer->setBody()
            if ($mailStyle === 'both') {
                $this->mailer->AltBody = $this->mailer->Body;
            }
        }

        if ($mailStyle === 'html' || $mailStyle === 'both') {
            if ($this->mailer instanceof FormatConfigurableMailerInterface) {
                $this->mailer->isHtml(true);
            }

            // If HTML body is empty try to convert the Plain template to html
            if (!$htmlBody) {
                $htmlBody = nl2br($this->replaceTags($language->_($mail->body), $plainData, true), false);
            }

            if ($useLayout) {
                // Add additional data to the layout template
                $this->addLayoutTemplateData([
                    'siteName' => $app->get('sitename'),
                    'lang'     => substr($this->language, 0, 2),
                    'mail'     => $mail,
                ]);

                $layout = $config->get('mail_htmllayout', 'mailtemplate');
                $logo   = (string) $config->get('mail_logofile', '');

                // Check alternative mailconfig
                if ((int) $config->get('alternative_mailconfig', 0) === 1) {
                    $layout = $params->get('htmllayout', $layout);
                    $logo   = $params->get('disable_logofile', 1) ? $logo : '' ;
                }

                // Add the logo to the mail as inline attachment
                if ($logo) {
                    $logo = Path::check(JPATH_ROOT . '/' . HTMLHelper::_('cleanImageURL', $logo)->url);
                    if (is_file(urldecode($logo))) {
                        # Attach the logo as inline attachment
                        $this->mailer->addAttachment($logo, 'site-logo', 'base64', mime_content_type($logo), 'inline');

                        // We need only the cid for attached logo file
                        $this->addLayoutTemplateData(['logo' => 'site-logo']);
                    }
                }

                // Check if layout is a template override
                $layoutParts = explode(':', $layout);

                if (\count($layoutParts) === 2) {
                    $layout = $layoutParts[1];
                }

                // Wrap the default Joomla mail template around the HTML body
                $layoutFile = new FileLayout('joomla.mail.' . $layout, null, ['client' => 'site']);

                // Set the template layout path if needed
                if (\count($layoutParts) === 2) {
                    $layoutFile->addIncludePaths([
                        JPATH_SITE . '/templates/' . $layoutParts[0] . '/html/layouts',
                        JPATH_SITE . '/templates/' . $layoutParts[0] . '/html/layouts/com_mails',
                    ]);
                }

                $htmlBody = $layoutFile->render(['mail' => $htmlBody, 'extra' => $this->layoutTemplateData]);

                $htmlBody = $this->replaceTags($language->_($htmlBody), $this->data, true);
            }

            $htmlBody = MailHelper::convertRelativeToAbsoluteUrls($htmlBody);

            $this->mailer->setBody($htmlBody);
        }

        if (!$this->isTest && $config->get('copy_mails') && $params->get('copyto')) {
            $this->mailer->addBcc($params->get('copyto'));
        }

        foreach ($this->recipients as $recipient) {
            switch ($recipient->type) {
                case 'cc':
                    $this->mailer->addCc($recipient->mail, $recipient->name);
                    break;
                case 'bcc':
                    $this->mailer->addBcc($recipient->mail, $recipient->name);
                    break;
                case 'to':
                default:
                    $this->mailer->addRecipient($recipient->mail, $recipient->name);
            }
        }

        if ($this->replyto) {
            $this->mailer->addReplyTo($this->replyto->mail, $this->replyto->name);
        } elseif ($replyTo) {
            $this->mailer->addReplyTo($replyTo, $replyToName);
        }

        if (trim($config->get('attachment_folder', ''))) {
            $folderPath = rtrim(Path::check(JPATH_ROOT . '/' . $config->get('attachment_folder')), \DIRECTORY_SEPARATOR);

            if ($folderPath && $folderPath !== Path::clean(JPATH_ROOT) && is_dir($folderPath)) {
                foreach ((array) json_decode($mail->attachments) as $attachment) {
                    $filePath = Path::check($folderPath . '/' . $attachment->file);

                    if (is_file($filePath)) {
                        $this->mailer->addAttachment($filePath, $this->getAttachmentName($filePath, $attachment->name));
                    }
                }
            }
        }

        $tmpAttachmentFiles = [];
        foreach ($this->attachments as $attachment) {
            if (is_file($attachment->file)) {
                $this->mailer->addAttachment($attachment->file, $this->getAttachmentName($attachment->file, $attachment->name));
            } elseif ($this->mailer instanceof Mail) {
                $this->mailer->addStringAttachment($attachment->file, $attachment->name);
            } else {
                // If the mailer does not support string attachments, create a temporary file and attach it
                $tmpFile = tempnam(JPATH_CACHE, 'mailattachment_');
                if (file_put_contents($tmpFile, $attachment->file) !== false) {
                    $this->mailer->addAttachment($tmpFile, $attachment->name);
                    $tmpAttachmentFiles[] = $tmpFile;
                }
            }
        }

        $success = $this->mailer->send();

        foreach ($tmpAttachmentFiles as $tmpFile) {
            @unlink($tmpFile);
        }

        return $success;
    }

    /**
     * Replace tags with their values recursively
     *
     * @param   string  $text    The template to process
     * @param   array   $tags    An associative array to replace in the template
     * @param   bool    $isHtml  Is the text an HTML text and requires escaping
     *
     * @return  string  Rendered mail template
     *
     * @since   4.0.0
     */
    protected function replaceTags($text, $tags, $isHtml = false)
    {
        foreach ($tags as $key => $value) {
            // If the value is NULL, replace with an empty string. NULL itself throws notices
            if (\is_null($value)) {
                $value = '';
            }

            if (\is_array($value)) {
                $matches = [];
                $pregKey = preg_quote(strtoupper($key), '/');

                if (preg_match_all('/{' . $pregKey . '}(.*?){\/' . $pregKey . '}/s', $text, $matches)) {
                    foreach ($matches[0] as $i => $match) {
                        $replacement = '';

                        foreach ($value as $name => $subvalue) {
                            if (\is_array($subvalue) && $name == $matches[1][$i]) {
                                $subvalue = implode("\n", $subvalue);

                                // Escape if necessary
                                if ($isHtml && \in_array(strtoupper($key), $this->unsafe_tags, true)) {
                                    $subvalue = htmlspecialchars($subvalue, ENT_QUOTES, 'UTF-8');
                                }

                                $replacement .= implode("\n", $subvalue);
                            } elseif (\is_array($subvalue)) {
                                $replacement .= $this->replaceTags($matches[1][$i], $subvalue, $isHtml);
                            } elseif (\is_string($subvalue) && $name == $matches[1][$i]) {
                                // Escape if necessary
                                if ($isHtml && \in_array(strtoupper($key), $this->unsafe_tags, true)) {
                                    $subvalue = htmlspecialchars($subvalue, ENT_QUOTES, 'UTF-8');
                                }

                                $replacement .= $subvalue;
                            }
                        }

                        $text = str_ireplace($match, $replacement, $text);
                    }
                }
            } else {
                // Escape if necessary
                if ($isHtml && \in_array(strtoupper($key), $this->unsafe_tags, true)) {
                    $value = htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
                }

                $text = str_ireplace('{' . strtoupper($key) . '}', $value, $text);
            }
        }

        return $text;
    }

    /**
     * Get a specific mail template for the given key and language.
     *
     * @param   string  $key       Template identifier
     * @param   string  $language  Language code of the template
     *
     * @return  \stdClass|null  An object with the data of the mail, or null if the template not found in the db.
     *
     * @since   6.2.0
     */
    protected function loadTemplate(string $key, string $language): ?\stdClass
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery();
        $query->select('*')
            ->from($db->quoteName('#__mail_templates'))
            ->where($db->quoteName('template_id') . ' = :key')
            ->whereIn($db->quoteName('language'), ['', $language], ParameterType::STRING)
            ->order($db->quoteName('language') . ' DESC')
            ->bind(':key', $key);
        $db->setQuery($query);
        $mail = $db->loadObject();

        if ($mail) {
            $mail->params = new Registry($mail->params);
        }

        return $mail;
    }

    /**
     * Get a specific mail template
     *
     * @param   string  $key       Template identifier
     * @param   string  $language  Language code of the template
     *
     * @return  object|null  An object with the data of the mail, or null if the template not found in the db.
     *
     * @since   4.0.0
     *
     * @deprecated 6.2.0 this will be removed without replacement in 8.0
     *             Use $app->bootComponent('com_mails')->getMVCFactory()->createModel('Template', 'Administrator')->getItem(); instead
     */
    public static function getTemplate($key, $language)
    {
        return (new self($key, $language))->loadTemplate($key, $language);
    }

    /**
     * Insert a new mail template into the system
     *
     * @param   string  $key       Mail template key
     * @param   string  $subject   A default subject (normally a translatable string)
     * @param   string  $body      A default body (normally a translatable string)
     * @param   array   $tags      Associative array of tags to replace
     * @param   string  $htmlbody  A default htmlbody (normally a translatable string)
     *
     * @return  boolean  True on success, false on failure
     *
     * @since   4.0.0
     *
     * @deprecated 6.2.0 this will be removed without replacement in 8.0
     *             Use $app->bootComponent('com_mails')->getMVCFactory()->createModel('Template', 'Administrator')->save(); instead
     */
    public static function createTemplate($key, $subject, $body, $tags, $htmlbody = '')
    {
        return Factory::getApplication()->bootComponent('com_mails')
            ->getMVCFactory()->createModel('Template', 'Administrator')->save([
                'template_id' => $key,
                'language'    => '',
                'subject'     => $subject,
                'body'        => $body,
                'htmlbody'    => $htmlbody,
                'params'      => json_encode(['tags' => (array) $tags]),
                'extension'   => explode('.', $key, 2)[0] ?? '',
                'attachments' => '',
            ]);
    }

    /**
     * Update an existing mail template
     *
     * @param   string  $key       Mail template key
     * @param   string  $subject   A default subject (normally a translatable string)
     * @param   string  $body      A default body (normally a translatable string)
     * @param   array   $tags      Associative array of tags to replace
     * @param   string  $htmlbody  A default htmlbody (normally a translatable string)
     *
     * @return  boolean  True on success, false on failure
     *
     * @since   4.0.0
     *
     * @deprecated 6.2.0 this will be removed without replacement in 8.0
     *             Use $app->bootComponent('com_mails')->getMVCFactory()->createModel('Template', 'Administrator')->save(); instead
     */
    public static function updateTemplate($key, $subject, $body, $tags, $htmlbody = '')
    {
        return Factory::getApplication()->bootComponent('com_mails')
            ->getMVCFactory()->createModel('Template', 'Administrator')->save([
                'template_id' => $key,
                'language'    => '',
                'subject'     => $subject,
                'body'        => $body,
                'htmlbody'    => $htmlbody,
                'params'      => json_encode(['tags' => (array) $tags]),
            ]);
    }

    /**
     * Method to delete a mail template
     *
     * @param   string  $key  The key of the mail template
     *
     * @return  boolean  True on success, false on failure
     *
     * @since   4.0.0
     *
     * @deprecated 6.2.0 this will be removed without replacement in 8.0
     *             Use $app->bootComponent('com_mails')->getMVCFactory()->createModel('Template', 'Administrator')->delete(); instead
     */
    public static function deleteTemplate($key)
    {
        return Factory::getApplication()->bootComponent('com_mails')
            ->getMVCFactory()->createModel('Template', 'Administrator')->delete($key);
    }

    /**
     * Check and if necessary fix the file name of an attachment so that the attached file
     * has the same extension as the source file, and not a different file extension
     *
     * @param   string  $file  Path to the file to be attached
     * @param   string  $name  The file name to be used for the attachment
     *
     * @return  string  The corrected file name for the attachment
     *
     * @since   4.0.0
     */
    protected function getAttachmentName(string $file, string $name): string
    {
        // If no name is given, do not process it further
        if (!trim($name)) {
            return '';
        }

        // Replace any placeholders.
        $name = $this->replaceTags($name, $this->data);

        // Get the file extension.
        $ext = File::getExt($file);

        // Strip off extension from $name and append extension of $file, if any
        return File::stripExt($name) . ($ext ? '.' . $ext : '');
    }
}
