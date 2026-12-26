<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_content
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Component\Content\Administrator\Service;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Service class for generating and validating article preview tokens.
 *
 * @since  __DEPLOY_VERSION__
 */
class PreviewTokenService
{
    /**
     * Generate a preview token and retain its signing key until the token expires.
     *
     * @param   int    $id                The article ID.
     * @param   int    $expiresInMinutes  The token lifetime in minutes.
     * @param   array  $keys              Existing preview signing keys.
     *
     * @return  array{token: string, keys: array}
     *
     * @since   __DEPLOY_VERSION__
     */
    public function createToken(int $id, int $expiresInMinutes, array $keys = []): array
    {
        $keys      = $this->normaliseKeys($keys);
        $now       = time();
        $expiresAt = $now + ($expiresInMinutes * 60);

        // Keep keys for previews that have not yet expired.
        foreach ($keys as $keyId => $keyData) {
            if (!isset($keyData['exp']) || !\is_int($keyData['exp']) || $keyData['exp'] <= $now) {
                unset($keys[$keyId]);
            }
        }

        $keyId = bin2hex(random_bytes(8));
        $key   = random_bytes(32);

        $payload = $this->encode(json_encode([
            'id'  => $id,
            'exp' => $expiresAt,
            'kid' => $keyId,
        ], JSON_THROW_ON_ERROR));

        $signature = $this->encode(hash_hmac('sha256', $payload, $key, true));

        $keys[$keyId] = [
            'key' => base64_encode($key),
            'exp' => $expiresAt,
        ];

        return [
            'token' => $payload . '.' . $signature,
            'keys'  => $keys,
        ];
    }

    /**
     * Validate a preview token against an article ID and its stored signing keys.
     *
     * @param   string  $token  The preview token.
     * @param   int     $id     The expected article ID.
     * @param   array   $keys   The article's stored preview signing keys.
     *
     * @return  bool
     *
     * @since   __DEPLOY_VERSION__
     */
    public function validateToken(string $token, int $id, array $keys): bool
    {
        $keys  = $this->normaliseKeys($keys);
        $parts = explode('.', $token);

        if (\count($parts) !== 2) {
            return false;
        }

        [$payload, $signature] = $parts;
        $decoded               = $this->decode($payload);

        if ($decoded === false) {
            return false;
        }

        try {
            $data = json_decode($decoded, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return false;
        }

        if (
            !\is_array($data)
            || !isset($data['id'], $data['exp'], $data['kid'])
            || !\is_int($data['id'])
            || !\is_int($data['exp'])
            || !\is_string($data['kid'])
            || $data['id'] !== $id
            || time() >= $data['exp']
            || !isset($keys[$data['kid']]['key'], $keys[$data['kid']]['exp'])
            || !\is_string($keys[$data['kid']]['key'])
            || !\is_int($keys[$data['kid']]['exp'])
            || $keys[$data['kid']]['exp'] !== $data['exp']
        ) {
            return false;
        }

        $key = base64_decode($keys[$data['kid']]['key'], true);

        if ($key === false || \strlen($key) !== 32) {
            return false;
        }

        $expectedSignature = $this->encode(hash_hmac('sha256', $payload, $key, true));

        return hash_equals($expectedSignature, $signature);
    }

    /**
     * Normalise stored preview key data returned by the Registry.
     *
     * @param   array  $keys  The stored preview signing keys.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    private function normaliseKeys(array $keys): array
    {
        foreach ($keys as $keyId => $keyData) {
            if ($keyData instanceof \stdClass) {
                $keyData = (array) $keyData;
            }

            if (!\is_array($keyData)) {
                unset($keys[$keyId]);

                continue;
            }

            $keys[$keyId] = $keyData;
        }

        return $keys;
    }

    /**
     * Encode binary data to URL-safe Base64.
     *
     * @param   string  $data  The data to encode.
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    private function encode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Decode URL-safe Base64 data.
     *
     * @param   string  $data  The data to decode.
     *
     * @return  string|false
     *
     * @since   __DEPLOY_VERSION__
     */
    private function decode(string $data): string|false
    {
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $data)) {
            return false;
        }

        $remainder = \strlen($data) % 4;

        if ($remainder) {
            $data .= str_repeat('=', 4 - $remainder);
        }

        return base64_decode(strtr($data, '-_', '+/'), true);
    }
}
