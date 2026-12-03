<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\VerificationCode\Model;

/**
 * Draws the random parts of an issued code
 */
interface SecretGeneratorInterface
{
    /**
     * A public challenge id
     *
     * @return string 22 characters, base64url of 16 random bytes
     */
    public function challengeId(): string;

    /**
     * A code of uniformly random digits
     *
     * @param int $length
     * @return string Exactly $length digits, leading zeros kept
     */
    public function digits(int $length): string;

    /**
     * A link token
     *
     * @return string 43 characters, base64url of 32 random bytes
     */
    public function token(): string;
}
