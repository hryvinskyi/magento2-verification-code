<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\VerificationCode\Model;

/**
 * Draws secrets from the system's cryptographically secure source
 *
 * Each digit of a code is drawn on its own, so every digit is uniform and a code may start with a zero. Ids and
 * tokens are random bytes in URL-safe base64 without padding.
 */
class RandomSecretGenerator implements SecretGeneratorInterface
{
    private const CHALLENGE_ID_BYTES = 16;
    private const TOKEN_BYTES = 32;

    /**
     * @inheritDoc
     */
    public function challengeId(): string
    {
        return $this->base64Url(random_bytes(self::CHALLENGE_ID_BYTES));
    }

    /**
     * @inheritDoc
     */
    public function digits(int $length): string
    {
        $code = '';
        for ($position = 0; $position < $length; $position++) {
            $code .= (string) random_int(0, 9);
        }

        return $code;
    }

    /**
     * @inheritDoc
     */
    public function token(): string
    {
        return $this->base64Url(random_bytes(self::TOKEN_BYTES));
    }

    /**
     * Bytes as URL-safe base64 without padding
     *
     * @param string $bytes
     * @return string
     */
    private function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
