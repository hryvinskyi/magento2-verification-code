<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\VerificationCode\Test\Unit\Fake;

use Hryvinskyi\VerificationCode\Api\KeyedHasherInterface;

/**
 * A readable stand-in for the keyed hasher that records every value it is asked to compare
 */
class HasherFake implements KeyedHasherInterface
{
    /**
     * @var list<string>
     */
    public array $compared = [];

    /**
     * @inheritDoc
     */
    public function hash(string $value): string
    {
        return 'hash(' . $value . ')';
    }

    /**
     * @inheritDoc
     */
    public function matches(string $value, string $hash): bool
    {
        $this->compared[] = $value;

        return $this->hash($value) === $hash;
    }

    /**
     * @inheritDoc
     */
    public function candidates(string $value): array
    {
        return [$this->hash($value)];
    }
}
