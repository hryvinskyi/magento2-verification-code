<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\VerificationCode\Cron;

use Hryvinskyi\Clock\Api\UtcClockInterface;
use Hryvinskyi\VerificationCode\Model\CodeStoreInterface;

/**
 * Deletes the codes that expired, or were used, more than a day ago
 *
 * A dead code is kept for a day, so that a late entry still meets it and is answered Expired or Unknown as it was
 * a moment before.
 */
class PurgeVerificationCodes
{
    private const KEPT_SECONDS = 86400;

    /**
     * @param CodeStoreInterface $store
     * @param UtcClockInterface $clock
     */
    public function __construct(
        private readonly CodeStoreInterface $store,
        private readonly UtcClockInterface $clock
    ) {
    }

    /**
     * Cron entry point
     *
     * @return void
     */
    public function execute(): void
    {
        $now = $this->clock->now();
        $this->store->purge($now->setTimestamp($now->getTimestamp() - self::KEPT_SECONDS));
    }
}
