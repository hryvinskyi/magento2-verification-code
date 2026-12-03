<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\VerificationCode\Test\Unit\Model;

use Hryvinskyi\VerificationCode\Model\KeyedHasher;
use Magento\Framework\App\DeploymentConfig;
use PHPUnit\Framework\TestCase;

/**
 * Hashes keyed with the deployment keys: new hashes under the newest key, older hashes still matching after a key is
 * added, and nothing hashed without a key
 */
class KeyedHasherTest extends TestCase
{
    public function testAValueHashedUnderAnOlderKeyStillMatchesAfterANewKeyIsAdded(): void
    {
        $hash = $this->hasher('older-key')->hash('ann@example.com');
        $rotated = $this->hasher("  older-key\n newer-key \n");

        self::assertTrue($rotated->matches('ann@example.com', $hash));
        self::assertFalse($rotated->matches('bob@example.com', $hash));
    }

    public function testNewHashesUseTheNewestKeyAndCandidatesListEveryKeyNewestFirst(): void
    {
        $hasher = $this->hasher("older-key\nnewer-key");

        self::assertSame(hash_hmac('sha256', 'ann@example.com', 'newer-key'), $hasher->hash('ann@example.com'));
        self::assertSame(
            [
                hash_hmac('sha256', 'ann@example.com', 'newer-key'),
                hash_hmac('sha256', 'ann@example.com', 'older-key'),
            ],
            $hasher->candidates('ann@example.com')
        );
    }

    public function testNothingIsHashedWhenTheInstallationHasNoDeploymentKey(): void
    {
        $this->expectException(\RuntimeException::class);

        $this->hasher(null)->hash('ann@example.com');
    }

    /**
     * @param string|null $keys The deployment configuration's crypt/key value
     * @return KeyedHasher
     */
    private function hasher(?string $keys): KeyedHasher
    {
        $config = $this->createMock(DeploymentConfig::class);
        $config->method('get')->willReturnCallback(
            static fn (?string $path = null): ?string => $path === 'crypt/key' ? $keys : null
        );

        return new KeyedHasher($config);
    }
}
