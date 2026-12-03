<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\VerificationCode\Test\Unit\Fake;

use Hryvinskyi\Clock\Api\UtcClockInterface;

/**
 * A clock the test sets
 */
class ClockFake implements UtcClockInterface
{
    /**
     * @param \DateTimeImmutable $now The instant it tells
     */
    public function __construct(public \DateTimeImmutable $now)
    {
    }

    /**
     * @inheritDoc
     */
    public function now(): \DateTimeImmutable
    {
        return $this->now;
    }
}
