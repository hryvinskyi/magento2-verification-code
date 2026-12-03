<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\VerificationCode\Model\Data;

use Hryvinskyi\VerificationCode\Api\Data\IssuedCodeInterface;

/**
 * A code just issued, with its plain code and optional link token
 */
class IssuedCode implements IssuedCodeInterface
{
    /**
     * @param string $challengeId
     * @param string $code
     * @param string|null $linkToken
     * @param \DateTimeImmutable $expiresAt
     */
    public function __construct(
        private readonly string $challengeId,
        private readonly string $code,
        private readonly ?string $linkToken,
        private readonly \DateTimeImmutable $expiresAt
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getChallengeId(): string
    {
        return $this->challengeId;
    }

    /**
     * @inheritDoc
     */
    public function getCode(): string
    {
        return $this->code;
    }

    /**
     * @inheritDoc
     */
    public function getLinkToken(): ?string
    {
        return $this->linkToken;
    }

    /**
     * @inheritDoc
     */
    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }
}
