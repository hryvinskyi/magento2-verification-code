<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\VerificationCode\Model;

use Hryvinskyi\VerificationCode\Api\KeyedHasherInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Config\ConfigOptionsListConstants;

/**
 * HMAC-SHA256 keyed with the installation's deployment keys
 *
 * The keys are read from the deployment configuration the way the platform's encryptor reads them: one value, the
 * keys separated by whitespace, the newest last. A comparison runs against every key without stopping at the first
 * match, so its time does not tell which key matched.
 */
class KeyedHasher implements KeyedHasherInterface
{
    private const ALGORITHM = 'sha256';

    /**
     * @param DeploymentConfig $deploymentConfig
     */
    public function __construct(private readonly DeploymentConfig $deploymentConfig)
    {
    }

    /**
     * @inheritDoc
     */
    public function hash(string $value): string
    {
        return hash_hmac(self::ALGORITHM, $value, $this->keysNewestFirst()[0]);
    }

    /**
     * @inheritDoc
     */
    public function matches(string $value, string $hash): bool
    {
        $matched = false;
        foreach ($this->candidates($value) as $candidate) {
            $matched = hash_equals($candidate, $hash) || $matched;
        }

        return $matched;
    }

    /**
     * @inheritDoc
     */
    public function candidates(string $value): array
    {
        return array_map(
            static fn (string $key): string => hash_hmac(self::ALGORITHM, $value, $key),
            $this->keysNewestFirst()
        );
    }

    /**
     * The deployment keys, the newest first
     *
     * @return non-empty-list<string>
     * @throws \RuntimeException When the installation has no deployment key
     */
    private function keysNewestFirst(): array
    {
        $configured = $this->deploymentConfig->get(ConfigOptionsListConstants::CONFIG_PATH_CRYPT_KEY);
        $keys = preg_split('/\s+/', trim(is_string($configured) ? $configured : ''), -1, PREG_SPLIT_NO_EMPTY);
        if ($keys === false || $keys === []) {
            throw new \RuntimeException('The installation has no deployment key to hash one-time secrets with.');
        }

        return array_reverse($keys);
    }
}
