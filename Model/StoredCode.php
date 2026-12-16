<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\VerificationCode\Model;

use Hryvinskyi\VerificationCode\Api\VerificationStatus;

/**
 * An issued code as it is kept, and the rules that refuse it before anything entered is compared
 *
 * A used code is Unknown, whoever used it; a code is Expired from the moment its lifetime ends; a code with every
 * entry counted is Exhausted. A link token obeys the first two only: it is not guessable, so it has no entry limit.
 */
class StoredCode
{
    /**
     * @param int $codeId
     * @param string $subject
     * @param string $codeHash
     * @param int $attempts Entries counted so far
     * @param int $maxAttempts
     * @param \DateTimeImmutable $expiresAt
     * @param \DateTimeImmutable|null $consumedAt When the code was used. The null default is needed: the compiled
     *     object manager builds a date of its own for a null given to a parameter without one.
     */
    public function __construct(
        private readonly int $codeId,
        private readonly string $subject,
        private readonly string $codeHash,
        private readonly int $attempts,
        private readonly int $maxAttempts,
        private readonly \DateTimeImmutable $expiresAt,
        private readonly ?\DateTimeImmutable $consumedAt = null
    ) {
    }

    /**
     * The row's id
     *
     * @return int
     */
    public function getCodeId(): int
    {
        return $this->codeId;
    }

    /**
     * Whom or what the code was issued for
     *
     * @return string
     */
    public function getSubject(): string
    {
        return $this->subject;
    }

    /**
     * The keyed hash of the challenge id and the code
     *
     * @return string
     */
    public function getCodeHash(): string
    {
        return $this->codeHash;
    }

    /**
     * Why an entered code is refused before it is compared
     *
     * @param \DateTimeImmutable $now
     * @return VerificationStatus|null Null when the code may be compared
     */
    public function codeRefusal(\DateTimeImmutable $now): ?VerificationStatus
    {
        $refusal = $this->tokenRefusal($now);
        if ($refusal !== null) {
            return $refusal;
        }

        return $this->attempts >= $this->maxAttempts ? VerificationStatus::Exhausted : null;
    }

    /**
     * Why the link token is refused
     *
     * @param \DateTimeImmutable $now
     * @return VerificationStatus|null Null when the token is live
     */
    public function tokenRefusal(\DateTimeImmutable $now): ?VerificationStatus
    {
        if ($this->consumedAt !== null) {
            return VerificationStatus::Unknown;
        }

        return $now >= $this->expiresAt ? VerificationStatus::Expired : null;
    }

    /**
     * The entries the code still allows once a number of them is counted
     *
     * @param int $attempts
     * @return int
     */
    public function attemptsLeftAfter(int $attempts): int
    {
        return max(0, $this->maxAttempts - $attempts);
    }
}
