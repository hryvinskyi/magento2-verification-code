<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\VerificationCode\Api\Data;

/**
 * A code just issued: the only moment its plain code and link token exist outside the person who receives them
 *
 * Neither the code nor the token is stored; only their keyed hashes are.
 *
 * @api
 */
interface IssuedCodeInterface
{
    /**
     * The public id of the challenge, which the code is verified against
     *
     * @return string 22 characters, base64url of 16 random bytes
     */
    public function getChallengeId(): string;

    /**
     * The plain code, to be delivered to the person
     *
     * @return string Digits only, leading zeros kept
     */
    public function getCode(): string;

    /**
     * The plain link token, when one was asked for
     *
     * @return string|null 43 characters, base64url of 32 random bytes
     */
    public function getLinkToken(): ?string;

    /**
     * The moment from which the code and the token are refused as expired
     *
     * @return \DateTimeImmutable
     */
    public function getExpiresAt(): \DateTimeImmutable;
}
