<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\VerificationCode\Test\Unit\Fake;

use Hryvinskyi\VerificationCode\Model\CodeStoreInterface;
use Hryvinskyi\VerificationCode\Model\StoredCode;

/**
 * Codes kept in memory, with the conditional writes of the real store, and two races the test can stage: another
 * request takes the last entry, or uses the code, between this request's read and its write
 */
class CodeStoreFake implements CodeStoreInterface
{
    /**
     * @var array<int, array{challengeId: string, purpose: string, subject: string, codeHash: string,
     *     tokenHash: ?string, attempts: int, maxAttempts: int, expiresAt: \DateTimeImmutable,
     *     consumedAt: ?\DateTimeImmutable}>
     */
    public array $rows = [];

    /**
     * @var bool Another request counts the last entry just before this request's reservation
     */
    public bool $anotherRequestTakesTheLastEntry = false;

    /**
     * @var bool Another request uses the code just before this request does
     */
    public bool $anotherRequestUsesTheCodeFirst = false;

    /**
     * @inheritDoc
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
    ): void {
        $this->consumeAll($purpose, $subject, $now);
        $this->rows[count($this->rows) + 1] = [
            'challengeId' => $challengeId,
            'purpose' => $purpose,
            'subject' => $subject,
            'codeHash' => $codeHash,
            'tokenHash' => $tokenHash,
            'attempts' => 0,
            'maxAttempts' => $maxAttempts,
            'expiresAt' => $expiresAt,
            'consumedAt' => null,
        ];
    }

    /**
     * @inheritDoc
     */
    public function findByChallenge(string $challengeId): ?StoredCode
    {
        foreach ($this->rows as $codeId => $row) {
            if ($row['challengeId'] === $challengeId) {
                return $this->code($codeId);
            }
        }

        return null;
    }

    /**
     * @inheritDoc
     */
    public function findByToken(string $purpose, array $tokenHashes): ?StoredCode
    {
        foreach ($this->rows as $codeId => $row) {
            if ($row['purpose'] === $purpose && in_array($row['tokenHash'], $tokenHashes, true)) {
                return $this->code($codeId);
            }
        }

        return null;
    }

    /**
     * @inheritDoc
     */
    public function reserveAttempt(int $codeId, \DateTimeImmutable $now): ?int
    {
        if ($this->anotherRequestTakesTheLastEntry) {
            $this->rows[$codeId]['attempts'] = $this->rows[$codeId]['maxAttempts'];
        }
        $row = $this->rows[$codeId];
        if ($row['consumedAt'] !== null || $row['attempts'] >= $row['maxAttempts'] || $row['expiresAt'] <= $now) {
            return null;
        }

        return ++$this->rows[$codeId]['attempts'];
    }

    /**
     * @inheritDoc
     */
    public function consume(int $codeId, \DateTimeImmutable $now): bool
    {
        if ($this->anotherRequestUsesTheCodeFirst) {
            $this->rows[$codeId]['consumedAt'] = $now;
        }
        if ($this->rows[$codeId]['consumedAt'] !== null) {
            return false;
        }
        $this->rows[$codeId]['consumedAt'] = $now;

        return true;
    }

    /**
     * @inheritDoc
     */
    public function consumeAll(string $purpose, string $subject, \DateTimeImmutable $now): void
    {
        foreach ($this->rows as $codeId => $row) {
            if ($row['purpose'] === $purpose && $row['subject'] === $subject && $row['consumedAt'] === null) {
                $this->rows[$codeId]['consumedAt'] = $now;
            }
        }
    }

    /**
     * @inheritDoc
     */
    public function purge(\DateTimeImmutable $before): int
    {
        throw new \LogicException('Purging is not part of these tests.');
    }

    /**
     * The stored code a row makes
     *
     * @param int $codeId
     * @return StoredCode
     */
    private function code(int $codeId): StoredCode
    {
        $row = $this->rows[$codeId];

        return new StoredCode(
            $codeId,
            $row['subject'],
            $row['codeHash'],
            $row['attempts'],
            $row['maxAttempts'],
            $row['expiresAt'],
            $row['consumedAt']
        );
    }
}
