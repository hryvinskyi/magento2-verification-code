<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\VerificationCode\Api;

use Hryvinskyi\VerificationCode\Api\Data\IssuedCodeInterface;
use Hryvinskyi\VerificationCode\Api\Data\VerificationResultInterface;

/**
 * One-time numeric codes, and optional one-time link tokens, issued for a purpose and a subject
 *
 * The purpose names what the code is for (the consumer's own word), the subject whom or what it is for (an e-mail
 * address, a customer id). A code is accepted once, until its lifetime runs out, and allows a limited number of
 * entries; each entry is counted before the code is compared, so parallel requests on one challenge compare at most
 * that many codes in total. A link token belongs to the same challenge: using either one uses up both.
 *
 * @api
 */
interface VerificationCodesInterface
{
    /**
     * Issue a new code; it replaces every unused code of the same purpose and subject, which stop working
     *
     * @param string $purpose What the code is for, 1 to 64 characters
     * @param string $subject Whom or what it is for, 1 to 255 characters
     * @param int $digits Length of the code, 6 to 8
     * @param int $lifetimeSeconds How long the code lives, at least 60
     * @param int $maxAttempts How many entries the code allows, at least 1
     * @param bool $withLinkToken Whether a link token is issued with the code
     * @return IssuedCodeInterface
     * @throws \InvalidArgumentException When an argument is outside its range
     */
    public function issue(
        string $purpose,
        string $subject,
        int $digits,
        int $lifetimeSeconds,
        int $maxAttempts,
        bool $withLinkToken
    ): IssuedCodeInterface;

    /**
     * Check a code a person entered; a right code is used up
     *
     * Spaces in the entered code are ignored. Anything else that is not the issued code is Wrong and counts as an
     * entry.
     *
     * @param string $challengeId
     * @param string $code
     * @return VerificationResultInterface
     */
    public function verify(string $challengeId, string $code): VerificationResultInterface;

    /**
     * Tell whether a link token is live, without using it up
     *
     * @param string $purpose The purpose the token was issued for
     * @param string $token
     * @return VerificationResultInterface Verified, with the subject, means the token is live
     */
    public function checkLinkToken(string $purpose, string $token): VerificationResultInterface;

    /**
     * Use a link token up
     *
     * @param string $purpose The purpose the token was issued for
     * @param string $token
     * @return VerificationResultInterface
     */
    public function verifyLinkToken(string $purpose, string $token): VerificationResultInterface;

    /**
     * Stop every unused code and token of a purpose and a subject from working
     *
     * @param string $purpose
     * @param string $subject
     * @return void
     */
    public function invalidate(string $purpose, string $subject): void;
}
