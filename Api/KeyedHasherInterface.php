<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\VerificationCode\Api;

/**
 * Keyed hashes of one-time secrets, so that a secret is stored only as a hash nobody without the deployment key can
 * compute
 *
 * The keys are the installation's deployment keys. A key added later becomes the newest; hashes made under an
 * older key keep matching.
 *
 * @api
 */
interface KeyedHasherInterface
{
    /**
     * HMAC-SHA256 of a value under the newest deployment key
     *
     * @param string $value
     * @return string 64 lowercase hex characters
     * @throws \RuntimeException When the installation has no deployment key
     */
    public function hash(string $value): string;

    /**
     * Whether a hash is the HMAC of a value under any deployment key, compared in constant time
     *
     * @param string $value
     * @param string $hash
     * @return bool
     * @throws \RuntimeException When the installation has no deployment key
     */
    public function matches(string $value, string $hash): bool;

    /**
     * The HMAC of a value under each deployment key, newest first, for looking a stored hash up by value
     *
     * @param string $value
     * @return list<string>
     * @throws \RuntimeException When the installation has no deployment key
     */
    public function candidates(string $value): array;
}
