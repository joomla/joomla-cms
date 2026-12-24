<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  Captcha.POWCaptcha
 *
 * @copyright   (C) 2025 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Plugin\Captcha\POWCaptcha\Provider;

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\Challenge;
use AltchaOrg\Altcha\CreateChallengeOptions;
use AltchaOrg\Altcha\Payload;
use AltchaOrg\Altcha\VerifySolutionOptions;
use Joomla\CMS\Application\CMSWebApplicationInterface;
use Joomla\CMS\Captcha\CaptchaProviderInterface;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\Registry\Registry;

\defined('_JEXEC') or die;

/**
 * Class POWCaptchaProvider
 *
 * @package  Joomla\Plugin\Captcha\POWCaptcha\Provider
 *
 * @since 6.1.0
 */
final class POWCaptchaProvider implements CaptchaProviderInterface
{
    /**
     * Number of PBKDF2 iterations the browser has to run for every attempt.
     *
     * @since  __DEPLOY_VERSION__
     */
    public const int COST = 1000;

    /**
     * Upper bound of the counter the browser has to find, per difficulty level.
     * The counter is picked randomly between half of the upper bound and the upper bound,
     * so the work needed is roughly COST * (0.75 * upper bound) PBKDF2 iterations.
     *
     * @since  __DEPLOY_VERSION__
     */
    public const int MAXCOUNTER_EASY     = 2000;
    public const int MAXCOUNTER_MODERATE = 5000;
    public const int MAXCOUNTER_HARD     = 10000;

    /**
     * Allowed range for the custom difficulty.
     *
     * @since  __DEPLOY_VERSION__
     */
    public const int MAXCOUNTER_MIN = 500;
    public const int MAXCOUNTER_MAX = 20000;

    /**
     * Session key holding the open challenges as challengeKey => expiry timestamp
     *
     * @since  __DEPLOY_VERSION__
     */
    protected const string SESSION_KEY = 'plg_captcha_powcaptcha.challenges';

    /**
     * Maximum number of open challenges kept per session, the oldest ones are dropped first
     *
     * @since  __DEPLOY_VERSION__
     */
    protected const int MAX_OPEN_CHALLENGES = 10;

    public function __construct(
        protected Registry $params,
        protected CMSWebApplicationInterface|null $application
    ) {
    }

    /**
     * Return Captcha name, CMD string.
     *
     * @return string
     */
    public function getName(): string
    {
        return 'powcaptcha';
    }

    /**
     * Gets the challenge HTML
     *
     * @param   string  $name        The name of the field. Not Used.
     * @param   array   $attributes  The id of the field.
     *
     * @return  string  The HTML to be embedded in the form.
     */
    public function display(string $name = '', array $attributes = []): string
    {
        if (!$this->application instanceof CMSWebApplicationInterface) {
            return '';
        }

        $document = $this->application->getDocument();
        $language = strtolower($this->application->getLanguage()->getTag());

        // Load assets
        $wa = $document->getWebAssetManager();
        $wa->getRegistry()->addExtensionRegistryFile('plg_captcha_powcaptcha');
        $wa->usePreset('plg_captcha_powcaptcha');

        // The CSP friendly build of the widget needs the workers and translations registered by our init script
        $pbkdf2Worker = HTMLHelper::_('mediaPath', 'js', 'vendor/altcha/workers/pbkdf2.js', ['relative' => true]);
        $shaWorker    = HTMLHelper::_('mediaPath', 'js', 'vendor/altcha/workers/sha.js', ['relative' => true]);

        $document->addScriptOptions(
            'plg_captcha_powcaptcha',
            [
                'language'   => $language,
                'algorithms' => [
                    'PBKDF2/SHA-256' => $pbkdf2Worker,
                    'PBKDF2/SHA-384' => $pbkdf2Worker,
                    'PBKDF2/SHA-512' => $pbkdf2Worker,
                    'SHA-256'        => $shaWorker,
                    'SHA-384'        => $shaWorker,
                    'SHA-512'        => $shaWorker,
                ],
                'strings' => [
                    'ariaLinkLabel'        => Text::_('PLG_CAPTCHA_POWCAPTCHA_ARIALINKLABEL'),
                    'error'                => Text::_('PLG_CAPTCHA_POWCAPTCHA_ERROR'),
                    'expired'              => Text::_('PLG_CAPTCHA_POWCAPTCHA_EXPIRED'),
                    'footer'               => Text::_('PLG_CAPTCHA_POWCAPTCHA_FOOTER'),
                    'label'                => Text::_('PLG_CAPTCHA_POWCAPTCHA_LABEL'),
                    'loading'              => Text::_('PLG_CAPTCHA_POWCAPTCHA_LOADING'),
                    'verificationRequired' => Text::_('PLG_CAPTCHA_POWCAPTCHA_VERIFICATIONREQUIRED'),
                    'verified'             => Text::_('PLG_CAPTCHA_POWCAPTCHA_VERIFIED'),
                    'verifying'            => Text::_('PLG_CAPTCHA_POWCAPTCHA_VERIFYING'),
                    'waitAlert'            => Text::_('PLG_CAPTCHA_POWCAPTCHA_WAITALERT'),
                ],
            ]
        );

        // Prepare markup
        $htmlAttributes = [
            'name'          => $name,
            'id'            => $attributes['id'] ?? '',
            'class'         => $attributes['class'] ?? '',
            'auto'          => $this->params->get('autosolve', 'onfocus'),
            'language'      => $language,
            'configuration' => json_encode(['hideFooter' => true, 'hideLogo' => true]),
            'challenge'     => Route::_(
                'index.php?option=com_ajax&plugin=powcaptcha&group=captcha&format=raw',
                false,
                false,
                true
            ),
        ];

        return \sprintf(
            '<altcha-widget %s></altcha-widget>',
            $this->renderAttributes($htmlAttributes)
        );
    }

    /**
     * Render an array of HTML attributes, skipping empty values and escaping every value
     *
     * @param   array  $attributes  The attributes as name => value pairs
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    private function renderAttributes(array $attributes): string
    {
        $output = [];

        foreach ($attributes as $attribute => $value) {
            $value = (string) $value;

            if ($value === '') {
                continue;
            }

            $output[] = $attribute . '="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '"';
        }

        return implode(' ', $output);
    }

    /**
     * Verify the users answer
     *
     * @param   null|string  $code  Answer provided by user.
     *
     * @return  bool  True if the answer is correct, false otherwise
     *
     * @throws  \RuntimeException
     */
    public function checkAnswer(?string $code = null): bool
    {
        if (!$this->application instanceof CMSWebApplicationInterface) {
            return false;
        }

        if (empty($code)) {
            return false;
        }

        // Decode the base64 encoded JSON payload posted by the widget
        try {
            $payload = Payload::fromBase64($code);
        } catch (\InvalidArgumentException | \TypeError) {
            return false;
        }

        // Before we verify the actual solution, let's first verify our challenge key.
        // The key is part of the signed challenge data, so it can't be tampered with.
        $challengeKey = $payload->challenge->parameters->data['challengeKey'] ?? null;

        if (!\is_string($challengeKey) || !preg_match('/^[a-f0-9]{32}$/', $challengeKey)) {
            return false;
        }

        // Check if challengeKey is valid
        $challenges = $this->getOpenChallenges();

        if (!isset($challenges[$challengeKey])) {
            // Key is unknown, already used or expired, return
            return false;
        }

        // Key is valid, check for solution
        $result = $this->getAltcha()->verifySolution(
            new VerifySolutionOptions(
                payload: $payload,
                algorithm: new Pbkdf2(),
            )
        );

        if (!$result->verified) {
            return false;
        }

        // Solution was valid, remove the key so it can't be used again
        unset($challenges[$challengeKey]);
        $this->application->getSession()->set(self::SESSION_KEY, $challenges);

        // It's valid!
        return true;
    }

    /**
     * Method to generate the actual altcha challenge
     *
     * @return Challenge
     */
    public function getChallenge(): Challenge
    {
        $maxCounter = $this->getMaxCounter();

        // Generate a random key for the challenge to prevent replay attacks.
        // That key is stored in the session and will be checked and invalidated for re-use during the verification process.
        $challengeKey = bin2hex(random_bytes(16));
        $expiresAt    = time() + (int) $this->params->get('expiration', 300);

        // Store the challenge key with its expiry time in the session, keeping only the most recent open challenges
        $challenges                = $this->getOpenChallenges();
        $challenges[$challengeKey] = $expiresAt;
        $challenges                = \array_slice($challenges, -self::MAX_OPEN_CHALLENGES, null, true);

        $this->application->getSession()->set(self::SESSION_KEY, $challenges);

        // Generate a deterministic challenge: the derived key is signed, so the solution can be verified without re-deriving it
        return $this->getAltcha()->createChallenge(
            new CreateChallengeOptions(
                algorithm: new Pbkdf2(),
                cost: self::COST,
                counter: random_int(intdiv($maxCounter, 2), $maxCounter),
                data: ['challengeKey' => $challengeKey],
                expiresAt: $expiresAt,
            )
        );
    }

    /**
     * Method to react on the setup of a captcha field. Gives the possibility
     * to change the field and/or the XML element for the field.
     *
     * @param   FormField         $field    Captcha field instance
     * @param   \SimpleXMLElement  $element  XML form definition
     *
     * @return void
     *
     * @throws  \RuntimeException
     */
    public function setupField(FormField $field, \SimpleXMLElement $element): void
    {
    }

    /**
     * Returns the open challenges of the current session, without the expired ones
     *
     * @return  array  challengeKey => expiry timestamp
     *
     * @since   __DEPLOY_VERSION__
     */
    private function getOpenChallenges(): array
    {
        $challenges = $this->application->getSession()->get(self::SESSION_KEY, []);
        $now        = time();

        return array_filter(
            \is_array($challenges) ? $challenges : [],
            static fn ($expires, $key) => \is_string($key) && \is_int($expires) && $expires >= $now,
            ARRAY_FILTER_USE_BOTH
        );
    }

    /**
     * Returns the upper bound for the counter, based on the configured difficulty
     *
     * @return  int
     *
     * @since   __DEPLOY_VERSION__
     */
    private function getMaxCounter(): int
    {
        return match ($this->params->get('difficulty', 'moderate')) {
            'easy'   => self::MAXCOUNTER_EASY,
            'hard'   => self::MAXCOUNTER_HARD,
            'custom' => min(
                self::MAXCOUNTER_MAX,
                max(self::MAXCOUNTER_MIN, (int) $this->params->get('maxcounter', self::MAXCOUNTER_MODERATE))
            ),
            default => self::MAXCOUNTER_MODERATE,
        };
    }

    /**
     * Returns the ALTCHA instance, using HMAC secrets derived from the site secret
     *
     * @return  Altcha
     *
     * @since   __DEPLOY_VERSION__
     */
    private function getAltcha(): Altcha
    {
        $secret = (string) $this->application->get('secret');

        return new Altcha(
            hmacSignatureSecret: hash_hmac('sha256', 'plg_captcha_powcaptcha.signature', $secret),
            hmacKeySignatureSecret: hash_hmac('sha256', 'plg_captcha_powcaptcha.keysignature', $secret),
        );
    }
}
