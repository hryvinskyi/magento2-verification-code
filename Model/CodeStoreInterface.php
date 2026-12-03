<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\VerificationCode\Model;

/**
 * Where issued codes are kept
 *
 * Every change that guards a limit is a conditional write that tells whether it took place, so that two requests
 * racing on one code cannot both pass the same check.
 */
interface CodeStoreInterface
{
    /**
     * Keep a new code, and mark every unused code of the same purpose and subject used, in one transaction
     *
     * @param string $challengeId
     * @param string $purpose
     * @param string $subject
     * @param string $codeHash
     * @param string|null $tokenHash
     * @param int $maxAttempts
     * @param \DateTimeImmutable $expiresAt
     * @param \DateTimeImmutable $now
     * @return void
     */
    public function add(
        string $challengeId,
        string $purpose,
        string $subject,
        string $codeHash,
        ?string $tokenHash,
        int $maxAttempts,
        \DateTimeImmutable $expiresAt,
        \DateTimeImmutable $now
    ): void;

    /**
     * The code of a challenge
     *
     * @param string $challengeId
     * @return StoredCode|null
     */
    public function findByChallenge(string $challengeId): ?StoredCode;

    /**
     * The code of a purpose whose link token hash is one of the given hashes
     *
     * @param string $purpose
     * @param list<string> $tokenHashes
     * @return StoredCode|null
     */
    public function findByToken(string $purpose, array $tokenHashes): ?StoredCode;

    /**
     * Count one entry, only while the code is unused, live at $now and has an entry left
     *
     * @param int $codeId
     * @param \DateTimeImmutable $now
     * @return int|null The entries counted after this one, or null when no entry was counted
     */
    public function reserveAttempt(int $codeId, \DateTimeImmutable $now): ?int;

    /**
     * Mark a code used, only when it is unused
     *
     * @param int $codeId
     * @param \DateTimeImmutable $now
     * @return bool Whether this call marked it
     */
    public function consume(int $codeId, \DateTimeImmutable $now): bool;

    /**
     * Mark every unused code of a purpose and a subject used
     *
     * @param string $purpose
     * @param string $subject
     * @param \DateTimeImmutable $now
     * @return void
     */
    public function consumeAll(string $purpose, string $subject, \DateTimeImmutable $now): void;

    /**
     * Delete the codes that expired, or were used, before a moment
     *
     * @param \DateTimeImmutable $before
     * @return int The codes deleted
     */
    public function purge(\DateTimeImmutable $before): int;
}
