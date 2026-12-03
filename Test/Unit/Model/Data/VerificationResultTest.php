<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\VerificationCode\Test\Unit\Model\Data;

use Hryvinskyi\VerificationCode\Api\VerificationStatus;
use Hryvinskyi\VerificationCode\Model\Data\VerificationResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * An answer that breaks its own contract cannot be made: a subject only with Verified, entries left only with Wrong
 */
class VerificationResultTest extends TestCase
{
    /**
     * @param VerificationStatus $status
     * @param string|null $subject
     * @param int $attemptsLeft
     */
    #[DataProvider('answersThatBreakTheContract')]
    public function testAnAnswerThatBreaksItsContractIsRefused(
        VerificationStatus $status,
        ?string $subject,
        int $attemptsLeft
    ): void {
        $this->expectException(\InvalidArgumentException::class);

        new VerificationResult($status, $subject, $attemptsLeft);
    }

    /**
     * @return array<string, array{VerificationStatus, string|null, int}>
     */
    public static function answersThatBreakTheContract(): array
    {
        return [
            'verified without a subject' => [VerificationStatus::Verified, null, 0],
            'a subject with another status' => [VerificationStatus::Wrong, 'ann@example.com', 1],
            'entries left with another status' => [VerificationStatus::Exhausted, null, 2],
            'fewer than no entries left' => [VerificationStatus::Wrong, null, -1],
        ];
    }
}
