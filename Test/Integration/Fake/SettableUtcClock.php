<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\VerificationCode\Test\Integration\Fake;

use Hryvinskyi\Clock\Api\UtcClockInterface;

/**
 * A clock the test sets, handed to the services under test in place of the application's clock
 */
class SettableUtcClock implements UtcClockInterface
{
    /**
     * @param \DateTimeImmutable $now The instant it tells
     */
    public function __construct(public \DateTimeImmutable $now)
    {
    }

    /**
     * Move the clock to a number of seconds from a moment
     *
     * @param string $utc Moment in UTC as Y-m-d H:i:s
     * @param int $seconds
     * @return void
     */
    public function setTo(string $utc, int $seconds = 0): void
    {
        $moment = new \DateTimeImmutable($utc, new \DateTimeZone('UTC'));
        $this->now = $moment->setTimestamp($moment->getTimestamp() + $seconds);
    }

    /**
     * @inheritDoc
     */
    public function now(): \DateTimeImmutable
    {
        return $this->now;
    }
}
