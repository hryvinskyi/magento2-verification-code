<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\VerificationCode\Test\Unit\Fake;

use Hryvinskyi\VerificationCode\Model\SecretGeneratorInterface;

/**
 * Draws known values: numbered challenge ids and tokens, and a code that starts with a zero
 */
class SecretGeneratorFake implements SecretGeneratorInterface
{
    private const DIGITS = '0123456789';

    /**
     * @var int
     */
    private int $drawn = 0;

    /**
     * @inheritDoc
     */
    public function challengeId(): string
    {
        return 'challenge-' . (++$this->drawn);
    }

    /**
     * @inheritDoc
     */
    public function digits(int $length): string
    {
        return substr(self::DIGITS, 0, $length);
    }

    /**
     * @inheritDoc
     */
    public function token(): string
    {
        return 'token-' . (++$this->drawn);
    }
}
