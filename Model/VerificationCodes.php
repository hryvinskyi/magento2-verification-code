<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\VerificationCode\Model;

use Hryvinskyi\Clock\Api\UtcClockInterface;
use Hryvinskyi\VerificationCode\Api\Data\IssuedCodeInterface;
use Hryvinskyi\VerificationCode\Api\Data\IssuedCodeInterfaceFactory;
use Hryvinskyi\VerificationCode\Api\Data\VerificationResultInterface;
use Hryvinskyi\VerificationCode\Api\Data\VerificationResultInterfaceFactory;
use Hryvinskyi\VerificationCode\Api\KeyedHasherInterface;
use Hryvinskyi\VerificationCode\Api\VerificationCodesInterface;
use Hryvinskyi\VerificationCode\Api\VerificationStatus;

/**
 * Issues one-time codes and link tokens and answers them
 *
 * A code is hashed together with its challenge id, so a stored hash says nothing about the same code under another
 * challenge; a token is hashed together with its purpose. An entered code is compared only after its entry has been
 * counted by a conditional write, so requests racing on one challenge compare at most as many codes as it allows;
 * the entry that turns out right counts too, which changes nothing a person sees.
 */
class VerificationCodes implements VerificationCodesInterface
{
    private const MIN_DIGITS = 6;
    private const MAX_DIGITS = 8;
    private const MIN_LIFETIME_SECONDS = 60;
    private const MAX_PURPOSE_LENGTH = 64;
    private const MAX_SUBJECT_LENGTH = 255;

    /**
     * @param CodeStoreInterface $store
     * @param KeyedHasherInterface $hasher
     * @param SecretGeneratorInterface $secrets
     * @param UtcClockInterface $clock
     * @param IssuedCodeInterfaceFactory $issuedCodes
     * @param VerificationResultInterfaceFactory $results
     */
    public function __construct(
        private readonly CodeStoreInterface $store,
        private readonly KeyedHasherInterface $hasher,
        private readonly SecretGeneratorInterface $secrets,
        private readonly UtcClockInterface $clock,
        private readonly IssuedCodeInterfaceFactory $issuedCodes,
        private readonly VerificationResultInterfaceFactory $results
    ) {
    }

    /**
     * @inheritDoc
     */
    public function issue(
        string $purpose,
        string $subject,
        int $digits,
        int $lifetimeSeconds,
        int $maxAttempts,
        bool $withLinkToken
    ): IssuedCodeInterface {
        $this->assertLength('purpose', $purpose, self::MAX_PURPOSE_LENGTH);
        $this->assertLength('subject', $subject, self::MAX_SUBJECT_LENGTH);
        if ($digits < self::MIN_DIGITS || $digits > self::MAX_DIGITS) {
            throw new \InvalidArgumentException(sprintf(
                'A verification code has %d to %d digits, %d asked.',
                self::MIN_DIGITS,
                self::MAX_DIGITS,
                $digits
            ));
        }
        if ($lifetimeSeconds < self::MIN_LIFETIME_SECONDS) {
            throw new \InvalidArgumentException(sprintf(
                'A verification code lives at least %d seconds, %d asked.',
                self::MIN_LIFETIME_SECONDS,
                $lifetimeSeconds
            ));
        }
        if ($maxAttempts < 1) {
            throw new \InvalidArgumentException('A verification code allows at least one entry.');
        }

        $now = $this->clock->now();
        $expiresAt = $now->setTimestamp($now->getTimestamp() + $lifetimeSeconds);
        $challengeId = $this->secrets->challengeId();
        $code = $this->secrets->digits($digits);
        $token = $withLinkToken ? $this->secrets->token() : null;

        $this->store->add(
            $challengeId,
            $purpose,
            $subject,
            $this->hasher->hash($this->codeInput($challengeId, $code)),
            $token === null ? null : $this->hasher->hash($this->tokenInput($purpose, $token)),
            $maxAttempts,
            $expiresAt,
            $now
        );

        return $this->issuedCodes->create([
            'challengeId' => $challengeId,
            'code' => $code,
            'linkToken' => $token,
            'expiresAt' => $expiresAt,
        ]);
    }

    /**
     * @inheritDoc
     */
    public function verify(string $challengeId, string $code): VerificationResultInterface
    {
        $now = $this->clock->now();
        $stored = $this->store->findByChallenge($challengeId);
        if ($stored === null) {
            return $this->result(VerificationStatus::Unknown);
        }
        $refusal = $stored->codeRefusal($now);
        if ($refusal !== null) {
            return $this->result($refusal);
        }

        $attempts = $this->store->reserveAttempt($stored->getCodeId(), $now);
        if ($attempts === null) {
            return $this->result($this->refusalAfterLostReservation($challengeId, $now));
        }

        $entered = (string) preg_replace('/\s+/', '', $code);
        if (!$this->hasher->matches($this->codeInput($challengeId, $entered), $stored->getCodeHash())) {
            return $this->result(VerificationStatus::Wrong, null, $stored->attemptsLeftAfter($attempts));
        }

        return $this->use($stored, $now);
    }

    /**
     * @inheritDoc
     */
    public function checkLinkToken(string $purpose, string $token): VerificationResultInterface
    {
        $now = $this->clock->now();
        $stored = $this->findByToken($purpose, $token);
        if ($stored === null) {
            return $this->result(VerificationStatus::Unknown);
        }
        $refusal = $stored->tokenRefusal($now);
        if ($refusal !== null) {
            return $this->result($refusal);
        }

        return $this->result(VerificationStatus::Verified, $stored->getSubject());
    }

    /**
     * @inheritDoc
     */
    public function verifyLinkToken(string $purpose, string $token): VerificationResultInterface
    {
        $now = $this->clock->now();
        $stored = $this->findByToken($purpose, $token);
        if ($stored === null) {
            return $this->result(VerificationStatus::Unknown);
        }
        $refusal = $stored->tokenRefusal($now);
        if ($refusal !== null) {
            return $this->result($refusal);
        }

        return $this->use($stored, $now);
    }

    /**
     * @inheritDoc
     */
    public function invalidate(string $purpose, string $subject): void
    {
        $this->store->consumeAll($purpose, $subject, $this->clock->now());
    }

    /**
     * Mark a code used; only the request whose write marked it is answered Verified
     *
     * @param StoredCode $stored
     * @param \DateTimeImmutable $now
     * @return VerificationResultInterface
     */
    private function use(StoredCode $stored, \DateTimeImmutable $now): VerificationResultInterface
    {
        if (!$this->store->consume($stored->getCodeId(), $now)) {
            return $this->result(VerificationStatus::Unknown);
        }

        return $this->result(VerificationStatus::Verified, $stored->getSubject());
    }

    /**
     * The answer when another request changed the code between the read and the reservation
     *
     * @param string $challengeId
     * @param \DateTimeImmutable $now
     * @return VerificationStatus
     */
    private function refusalAfterLostReservation(string $challengeId, \DateTimeImmutable $now): VerificationStatus
    {
        $stored = $this->store->findByChallenge($challengeId);
        if ($stored === null) {
            return VerificationStatus::Unknown;
        }

        return $stored->codeRefusal($now) ?? VerificationStatus::Exhausted;
    }

    /**
     * The code a link token belongs to, looked up by its hash under every deployment key
     *
     * @param string $purpose
     * @param string $token
     * @return StoredCode|null
     */
    private function findByToken(string $purpose, string $token): ?StoredCode
    {
        if ($token === '') {
            return null;
        }

        return $this->store->findByToken($purpose, $this->hasher->candidates($this->tokenInput($purpose, $token)));
    }

    /**
     * What a code's hash is made of: the code bound to its challenge
     *
     * @param string $challengeId
     * @param string $code
     * @return string
     */
    private function codeInput(string $challengeId, string $code): string
    {
        return $challengeId . ':' . $code;
    }

    /**
     * What a token's hash is made of: the token bound to its purpose
     *
     * @param string $purpose
     * @param string $token
     * @return string
     */
    private function tokenInput(string $purpose, string $token): string
    {
        return $purpose . ':' . $token;
    }

    /**
     * An answer from the result factory
     *
     * @param VerificationStatus $status
     * @param string|null $subject
     * @param int $attemptsLeft
     * @return VerificationResultInterface
     */
    private function result(
        VerificationStatus $status,
        ?string $subject = null,
        int $attemptsLeft = 0
    ): VerificationResultInterface {
        return $this->results->create([
            'status' => $status,
            'subject' => $subject,
            'attemptsLeft' => $attemptsLeft,
        ]);
    }

    /**
     * Refuse a text that is empty or longer than the column that keeps it
     *
     * @param string $name
     * @param string $value
     * @param int $maxLength
     * @return void
     * @throws \InvalidArgumentException
     */
    private function assertLength(string $name, string $value, int $maxLength): void
    {
        $length = mb_strlen($value);
        if ($length < 1 || $length > $maxLength) {
            throw new \InvalidArgumentException(sprintf(
                'A verification code %s has 1 to %d characters, %d given.',
                $name,
                $maxLength,
                $length
            ));
        }
    }
}
