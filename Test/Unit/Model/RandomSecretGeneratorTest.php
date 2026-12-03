<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\VerificationCode\Test\Unit\Model;

use Hryvinskyi\VerificationCode\Model\RandomSecretGenerator;
use PHPUnit\Framework\TestCase;

/**
 * The shapes of the drawn secrets: codes of exactly the asked number of digits (a code that starts with a zero
 * keeps it), and challenge ids and link tokens in URL-safe base64 without padding
 */
class RandomSecretGeneratorTest extends TestCase
{
    /** Draws enough that a code starting with a zero turns up with near certainty (each draw: one in ten) */
    private const DRAWS = 200;

    public function testEveryDrawHasItsShape(): void
    {
        $generator = new RandomSecretGenerator();

        $codes = [];
        for ($draw = 0; $draw < self::DRAWS; $draw++) {
            $codes[] = $generator->digits(6);
            self::assertMatchesRegularExpression('/^\d{8}$/', $generator->digits(8));
            self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{22}$/', $generator->challengeId());
            self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $generator->token());
        }

        foreach ($codes as $code) {
            self::assertMatchesRegularExpression('/^\d{6}$/', $code);
        }
        self::assertGreaterThan(1, count(array_unique($codes)));
    }
}
