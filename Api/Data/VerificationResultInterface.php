<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\VerificationCode\Api\Data;

use Hryvinskyi\VerificationCode\Api\VerificationStatus;

/**
 * The answer to one code or link token
 *
 * @api
 */
interface VerificationResultInterface
{
    /**
     * What the code or token turned out to be
     *
     * @return VerificationStatus
     */
    public function getStatus(): VerificationStatus;

    /**
     * The subject the code was issued for
     *
     * @return string|null Set when the status is Verified, null otherwise
     */
    public function getSubject(): ?string;

    /**
     * How many more entries the code allows
     *
     * @return int 0 unless the status is Wrong; 0 with Wrong on the last allowed entry
     */
    public function getAttemptsLeft(): int;
}
