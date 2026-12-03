<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\VerificationCode\Test\Integration\Fake;

use Hryvinskyi\VerificationCode\Model\SecretGeneratorInterface;

/**
 * Draws the same challenge id every time, which the real generator never does
 */
class SameChallengeIdGenerator implements SecretGeneratorInterface
{
    /**
     * @inheritDoc
     */
    public function challengeId(): string
    {
        return 'AAAAAAAAAAAAAAAAAAAAAA';
    }

    /**
     * @inheritDoc
     */
    public function digits(int $length): string
    {
        return str_repeat('7', $length);
    }

    /**
     * @inheritDoc
     */
    public function token(): string
    {
        return str_repeat('B', 43);
    }
}
