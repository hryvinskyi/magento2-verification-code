<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\VerificationCode\Model\Data;

use Hryvinskyi\VerificationCode\Api\Data\VerificationResultInterface;
use Hryvinskyi\VerificationCode\Api\VerificationStatus;

/**
 * The answer to one code or link token, which cannot be made in a shape its contract rules out: a subject comes only
 * with Verified, entries left only with Wrong, and never fewer than none
 */
class VerificationResult implements VerificationResultInterface
{
    /**
     * @param VerificationStatus $status
     * @param string|null $subject
     * @param int $attemptsLeft
     * @throws \InvalidArgumentException When the answer breaks its contract
     */
    public function __construct(
        private readonly VerificationStatus $status,
        private readonly ?string $subject = null,
        private readonly int $attemptsLeft = 0
    ) {
        if (($status === VerificationStatus::Verified) !== ($subject !== null)) {
            throw new \InvalidArgumentException('A verification answer carries a subject exactly when it is Verified.');
        }
        if ($attemptsLeft < 0) {
            throw new \InvalidArgumentException('A verification answer cannot leave fewer than no entries.');
        }
        if ($attemptsLeft !== 0 && $status !== VerificationStatus::Wrong) {
            throw new \InvalidArgumentException('Only a Wrong verification answer tells the entries left.');
        }
    }

    /**
     * @inheritDoc
     */
    public function getStatus(): VerificationStatus
    {
        return $this->status;
    }

    /**
     * @inheritDoc
     */
    public function getSubject(): ?string
    {
        return $this->subject;
    }

    /**
     * @inheritDoc
     */
    public function getAttemptsLeft(): int
    {
        return $this->attemptsLeft;
    }
}
