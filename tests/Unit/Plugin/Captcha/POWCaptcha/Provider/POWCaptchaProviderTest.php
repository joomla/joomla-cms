<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Extension
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Plugin\Captcha\POWCaptcha\Provider;

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\Payload;
use AltchaOrg\Altcha\Solution;
use AltchaOrg\Altcha\SolveChallengeOptions;
use Joomla\CMS\Application\CMSWebApplicationInterface;
use Joomla\Plugin\Captcha\POWCaptcha\Provider\POWCaptchaProvider;
use Joomla\Registry\Registry;
use Joomla\Session\SessionInterface;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Test class for the proof of work CAPTCHA provider
 *
 * @package     Joomla.UnitTest
 * @subpackage  POWCaptcha
 *
 * @since       __DEPLOY_VERSION__
 */
#[TestDox('The proof of work CAPTCHA provider')]
class POWCaptchaProviderTest extends UnitTestCase
{
    /**
     * The site secret
     *
     * @var string
     *
     * @since __DEPLOY_VERSION__
     */
    private const SECRET = 'unit-test-secret';

    /**
     * In memory session storage
     *
     * @var array
     *
     * @since __DEPLOY_VERSION__
     */
    private array $sessionData = [];

    /**
     * Creates a provider with a mocked application and an in memory session
     *
     * @param   array  $params  The plugin parameters
     *
     * @return  POWCaptchaProvider
     *
     * @since   __DEPLOY_VERSION__
     */
    private function createProvider(array $params = []): POWCaptchaProvider
    {
        $this->sessionData = [];

        $session = $this->createStub(SessionInterface::class);
        $session->method('get')->willReturnCallback(
            fn (string $name, $default = null) => $this->sessionData[$name] ?? $default
        );
        $session->method('set')->willReturnCallback(
            function (string $name, $value = null) {
                $this->sessionData[$name] = $value;

                return null;
            }
        );

        $app = $this->createStub(CMSWebApplicationInterface::class);
        $app->method('getSession')->willReturn($session);
        $app->method('get')->willReturnCallback(
            fn (string $name, $default = null) => $name === 'secret' ? self::SECRET : $default
        );

        // Use the lowest difficulty by default to keep solving the challenge fast
        return new POWCaptchaProvider(
            new Registry($params + ['difficulty' => 'custom', 'maxcounter' => POWCaptchaProvider::MAXCOUNTER_MIN]),
            $app
        );
    }

    /**
     * Fetches a challenge from the provider and solves it like the browser would
     *
     * @param   POWCaptchaProvider  $provider  The provider
     *
     * @return  Payload
     *
     * @since   __DEPLOY_VERSION__
     */
    private function solveChallenge(POWCaptchaProvider $provider): Payload
    {
        $challenge = $provider->getChallenge();

        // Solving doesn't need the secrets, only verifying does
        $solution = (new Altcha(hmacSignatureSecret: 'irrelevant'))->solveChallenge(
            new SolveChallengeOptions(challenge: $challenge, algorithm: new Pbkdf2())
        );

        $this->assertNotNull($solution, 'The challenge could not be solved');

        return new Payload($challenge, $solution);
    }

    /**
     * Solving a PBKDF2 challenge takes a few seconds, so one solution is used for the whole verification flow
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('verifies a solution: tampered key, swapped challenge key, other session, valid once, then replay')]
    public function testVerificationFlow()
    {
        $provider = $this->createProvider();
        $payload  = $this->solveChallenge($provider);
        $valid    = $payload->toBase64();

        // The derived key is the proof of work, the counter is informational only
        $derivedKey    = $payload->solution->derivedKey;
        $derivedKey[0] = $derivedKey[0] === '0' ? '1' : '0';
        $wrong         = new Payload($payload->challenge, new Solution($payload->solution->counter, $derivedKey));

        $this->assertFalse($provider->checkAnswer($wrong->toBase64()), 'A wrong derived key must be rejected');

        // Point the solved challenge at another challenge key of this session: the signature must no longer match
        $otherKey = $provider->getChallenge()->parameters->data['challengeKey'];
        $swapped  = $payload->toArray();

        $swapped['challenge']['parameters']['data']['challengeKey'] = $otherKey;

        $this->assertFalse(
            $provider->checkAnswer(base64_encode(json_encode($swapped))),
            'A challenge key that is not covered by the signature must be rejected'
        );

        $session = $this->sessionData;

        // Simulate another session that never requested this challenge
        $this->sessionData = [];
        $this->assertFalse($provider->checkAnswer($valid), 'A challenge from another session must be rejected');
        $this->sessionData = $session;

        $this->assertTrue($provider->checkAnswer($valid), 'A valid solution must be accepted');
        $this->assertFalse($provider->checkAnswer($valid), 'A solution must not be accepted twice');
    }

    /**
     * Data provider for malformed payloads
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function malformedPayloadProvider(): array
    {
        $encode = fn ($data) => base64_encode(json_encode($data));

        return [
            'null'                      => [null],
            'empty string'              => [''],
            'no base64'                 => ['%%%not-base64%%%'],
            'no json'                   => [base64_encode('not json')],
            'json scalar'               => [base64_encode('42')],
            'missing solution'          => [$encode(['challenge' => []])],
            'challenge is a string'     => [$encode(['challenge' => 'x', 'solution' => []])],
            'empty challenge'           => [$encode(['challenge' => [], 'solution' => []])],
            'parameters not an array'   => [$encode(['challenge' => ['parameters' => 'x'], 'solution' => ['counter' => 1, 'derivedKey' => 'x']])],
            'challengeKey wrong format' => [$encode([
                'challenge' => ['parameters' => ['algorithm' => 'PBKDF2/SHA-256', 'nonce' => 'x', 'salt' => 'x', 'cost' => 1, 'keyLength' => 32, 'keyPrefix' => 'x', 'data' => ['challengeKey' => '../../etc']], 'signature' => 'x'],
                'solution'  => ['counter' => 1, 'derivedKey' => 'x'],
            ])],
            'unknown challengeKey' => [$encode([
                'challenge' => ['parameters' => ['algorithm' => 'PBKDF2/SHA-256', 'nonce' => 'x', 'salt' => 'x', 'cost' => 1, 'keyLength' => 32, 'keyPrefix' => 'x', 'data' => ['challengeKey' => str_repeat('a', 32)]], 'signature' => 'x'],
                'solution'  => ['counter' => 1, 'derivedKey' => 'x'],
            ])],
        ];
    }

    /**
     * @param   string|null  $code  The submitted payload
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('malformedPayloadProvider')]
    #[TestDox('rejects a malformed payload ($_dataName)')]
    public function testMalformedPayloadIsRejected(?string $code)
    {
        $this->assertFalse($this->createProvider()->checkAnswer($code));
    }

    /**
     * Data provider for the custom difficulty
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function customDifficultyProvider(): array
    {
        return [
            'within the bounds' => [8000, 8000],
            'below the minimum' => [0, POWCaptchaProvider::MAXCOUNTER_MIN],
            'negative'          => [-5, POWCaptchaProvider::MAXCOUNTER_MIN],
            'above the maximum' => [999999999, POWCaptchaProvider::MAXCOUNTER_MAX],
            'not a number'      => ['abc', POWCaptchaProvider::MAXCOUNTER_MIN],
        ];
    }

    /**
     * @param   mixed  $configured  The configured maximum counter
     * @param   int    $expected    The upper bound used for the challenge
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('customDifficultyProvider')]
    #[TestDox('keeps the custom difficulty within its bounds ($_dataName)')]
    public function testCustomDifficultyIsClamped($configured, int $expected)
    {
        $method = new \ReflectionMethod(POWCaptchaProvider::class, 'getMaxCounter');

        $this->assertSame(
            $expected,
            $method->invoke($this->createProvider(['difficulty' => 'custom', 'maxcounter' => $configured]))
        );
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('uses the moderate difficulty for unknown values')]
    public function testUnknownDifficultyFallsBackToModerate()
    {
        $method = new \ReflectionMethod(POWCaptchaProvider::class, 'getMaxCounter');

        $this->assertSame(
            POWCaptchaProvider::MAXCOUNTER_MODERATE,
            $method->invoke($this->createProvider(['difficulty' => 'MODERATE']))
        );
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('stores the challenge key in the signed challenge data')]
    public function testChallengeKeyIsSigned()
    {
        $provider  = $this->createProvider();
        $challenge = $provider->getChallenge();
        $key       = $challenge->parameters->data['challengeKey'] ?? null;

        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', (string) $key);
        $this->assertNotEmpty($challenge->signature);
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('escapes the attributes of the widget and skips empty ones')]
    public function testAttributesAreEscaped()
    {
        $method = new \ReflectionMethod(POWCaptchaProvider::class, 'renderAttributes');

        $html = $method->invoke(
            $this->createProvider(),
            [
                'id'            => '',
                'class'         => 'a" onmouseover="alert(1)',
                'configuration' => '{"hideFooter":true}',
                'challenge'     => '/index.php?option=com_ajax&format=raw',
            ]
        );

        $this->assertSame(
            'class="a&quot; onmouseover=&quot;alert(1)" configuration="{&quot;hideFooter&quot;:true}" challenge="/index.php?option=com_ajax&amp;format=raw"',
            $html
        );
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('keeps a limited number of open challenges in the session')]
    public function testOpenChallengesAreLimited()
    {
        $provider = $this->createProvider();
        $first    = $this->solveChallenge($provider)->toBase64();

        for ($i = 0; $i < 25; $i++) {
            $provider->getChallenge();
        }

        $this->assertCount(1, $this->sessionData, 'All challenges must be stored under a single session key');
        $this->assertCount(10, reset($this->sessionData));
        $this->assertFalse($provider->checkAnswer($first), 'The oldest challenge must have been dropped');

        // The most recent challenge is still accepted
        $this->assertTrue($provider->checkAnswer($this->solveChallenge($provider)->toBase64()));
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('removes used and expired challenges from the session')]
    public function testUsedAndExpiredChallengesAreRemoved()
    {
        $provider = $this->createProvider();

        $this->assertTrue($provider->checkAnswer($this->solveChallenge($provider)->toBase64()));
        $this->assertSame([], reset($this->sessionData), 'A used challenge must be removed');

        // Expire every open challenge, the next request must clean them up
        $provider->getChallenge();
        $key                     = array_key_first($this->sessionData);
        $this->sessionData[$key] = array_map(fn () => time() - 1, $this->sessionData[$key]);

        $provider->getChallenge();

        $this->assertCount(1, $this->sessionData[$key]);
    }
}
