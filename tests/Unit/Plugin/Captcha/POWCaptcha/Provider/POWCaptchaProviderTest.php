<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Extension
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Plugin\Captcha\POWCaptcha\Provider;

use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\Hasher\Algorithm;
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
     * The secret used to sign the challenges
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
        return new POWCaptchaProvider(new Registry($params + ['difficulty' => 'custom', 'maxnumber' => 10000]), $app);
    }

    /**
     * Builds the payload the ALTCHA widget would submit
     *
     * @param   array  $data  The payload data
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    private function encodePayload(array $data): string
    {
        return base64_encode(json_encode($data));
    }

    /**
     * Fetches a challenge from the provider and solves it like the browser would
     *
     * @param   POWCaptchaProvider  $provider  The provider
     *
     * @return  string  The payload to submit
     *
     * @since   __DEPLOY_VERSION__
     */
    private function solveChallenge(POWCaptchaProvider $provider): string
    {
        $challenge = $provider->getChallenge();
        $solution  = (new Altcha(self::SECRET))->solveChallenge(
            $challenge->challenge,
            $challenge->salt,
            Algorithm::from($challenge->algorithm),
            $challenge->maxNumber
        );

        $this->assertNotNull($solution, 'The challenge could not be solved');

        return $this->encodePayload([
            'algorithm' => $challenge->algorithm,
            'challenge' => $challenge->challenge,
            'number'    => $solution->number,
            'salt'      => $challenge->salt,
            'signature' => $challenge->signature,
        ]);
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('accepts a valid solution exactly once')]
    public function testValidSolutionIsAcceptedOnce()
    {
        $provider = $this->createProvider();
        $payload  = $this->solveChallenge($provider);

        $this->assertTrue($provider->checkAnswer($payload));
        $this->assertFalse($provider->checkAnswer($payload), 'A solution must not be accepted twice');
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('rejects a solution for a challenge that was not issued in this session')]
    public function testSolutionFromOtherSessionIsRejected()
    {
        $provider = $this->createProvider();
        $payload  = $this->solveChallenge($provider);

        // Simulate another session that never requested this challenge
        $this->sessionData = [];

        $this->assertFalse($provider->checkAnswer($payload));
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('rejects a solution with a wrong number')]
    public function testWrongSolutionIsRejected()
    {
        $provider = $this->createProvider();
        $data     = json_decode(base64_decode($this->solveChallenge($provider)), true);

        $data['number']++;

        $this->assertFalse($provider->checkAnswer($this->encodePayload($data)));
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
        $encode = fn (array $data) => base64_encode(json_encode($data));

        return [
            'null'                      => [null],
            'empty string'              => [''],
            'no base64'                 => ['%%%not-base64%%%'],
            'no json'                   => [base64_encode('not json')],
            'json scalar'               => [base64_encode('42')],
            'missing salt'              => [$encode(['number' => 1])],
            'salt is not a string'      => [$encode(['salt' => ['challengeKey=abc']])],
            'salt without query'        => [$encode(['salt' => 'challengeKey=' . str_repeat('a', 32)])],
            'salt without challengeKey' => [$encode(['salt' => 'abc?expires=123'])],
            'challengeKey is an array'  => [$encode(['salt' => 'abc?challengeKey[]=1'])],
            'challengeKey wrong format' => [$encode(['salt' => 'abc?challengeKey=../../etc'])],
            'unknown challengeKey'      => [$encode(['salt' => 'abc?challengeKey=' . str_repeat('a', 32)])],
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
    #[TestDox('rejects a malformed payload without raising warnings ($_dataName)')]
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
            'within the bounds' => [250000, 250000],
            'below the minimum' => [0, 10000],
            'negative'          => [-5, 10000],
            'above the maximum' => [999999999, 1000000],
            'not a number'      => ['abc', 10000],
        ];
    }

    /**
     * @param   mixed  $configured  The configured maximum number
     * @param   int    $expected    The maximum number used for the challenge
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('customDifficultyProvider')]
    #[TestDox('keeps the custom difficulty within its bounds ($_dataName)')]
    public function testCustomDifficultyIsClamped($configured, int $expected)
    {
        $challenge = $this->createProvider(['difficulty' => 'custom', 'maxnumber' => $configured])->getChallenge();

        $this->assertSame($expected, $challenge->maxNumber);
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
                'id'           => '',
                'class'        => 'a" onmouseover="alert(1)',
                'hidefooter'   => true,
                'challengeurl' => '/index.php?option=com_ajax&format=raw',
            ]
        );

        $this->assertSame(
            'class="a&quot; onmouseover=&quot;alert(1)" hidefooter="1" challengeurl="/index.php?option=com_ajax&amp;format=raw"',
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
        $first    = $this->solveChallenge($provider);

        for ($i = 0; $i < 25; $i++) {
            $provider->getChallenge();
        }

        $this->assertCount(1, $this->sessionData, 'All challenges must be stored under a single session key');
        $this->assertCount(10, reset($this->sessionData));
        $this->assertFalse($provider->checkAnswer($first), 'The oldest challenge must have been dropped');

        // The most recent challenge is still accepted
        $this->assertTrue($provider->checkAnswer($this->solveChallenge($provider)));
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

        $this->assertTrue($provider->checkAnswer($this->solveChallenge($provider)));
        $this->assertSame([], reset($this->sessionData), 'A used challenge must be removed');

        // Expire every open challenge, the next request must clean them up
        $provider->getChallenge();
        $key                     = array_key_first($this->sessionData);
        $this->sessionData[$key] = array_map(fn () => time() - 1, $this->sessionData[$key]);

        $provider->getChallenge();

        $this->assertCount(1, $this->sessionData[$key]);
    }
}
