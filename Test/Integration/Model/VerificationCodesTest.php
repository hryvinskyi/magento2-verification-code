<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\VerificationCode\Test\Integration\Model;

use Hryvinskyi\VerificationCode\Api\KeyedHasherInterface;
use Hryvinskyi\VerificationCode\Api\VerificationCodesInterface;
use Hryvinskyi\VerificationCode\Api\VerificationStatus;
use Hryvinskyi\VerificationCode\Model\ResourceModel\CodeStore;
use Hryvinskyi\VerificationCode\Test\Integration\Fake\SameChallengeIdGenerator;
use Hryvinskyi\VerificationCode\Test\Integration\Fake\SettableUtcClock;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\DuplicateException;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Codes through the service the container builds, kept in the real table: a use and an entry written by one call
 * are seen by the next, a link token is found by its keyed hash, and the table's keys hold
 */
#[DbIsolation(true)]
class VerificationCodesTest extends TestCase
{
    private const NOW = '2026-12-02 10:00:00';
    private const PURPOSE = 'hryvinskyi_verification_code_test';

    /**
     * @var SettableUtcClock
     */
    private SettableUtcClock $clock;

    protected function setUp(): void
    {
        $this->clock = new SettableUtcClock(new \DateTimeImmutable(self::NOW, new \DateTimeZone('UTC')));
    }

    public function testTheRightCodeIsVerifiedOnceAndUnknownTheSecondTime(): void
    {
        $codes = $this->codes();
        $issued = $codes->issue(self::PURPOSE, 'ann@example.com', 6, 600, 5, false);

        $first = $codes->verify($issued->getChallengeId(), $issued->getCode());
        $second = $codes->verify($issued->getChallengeId(), $issued->getCode());

        self::assertSame(
            [VerificationStatus::Verified, 'ann@example.com'],
            [$first->getStatus(), $first->getSubject()]
        );
        self::assertSame(VerificationStatus::Unknown, $second->getStatus());
    }

    public function testAnEntryCountedByOneCallIsCountedForTheNext(): void
    {
        $codes = $this->codes();
        $issued = $codes->issue(self::PURPOSE, 'ann@example.com', 6, 600, 1, false);
        $wrong = $issued->getCode() === '000000' ? '111111' : '000000';

        $first = $codes->verify($issued->getChallengeId(), $wrong);
        $second = $codes->verify($issued->getChallengeId(), $issued->getCode());

        self::assertSame([VerificationStatus::Wrong, 0], [$first->getStatus(), $first->getAttemptsLeft()]);
        self::assertSame(VerificationStatus::Exhausted, $second->getStatus());
    }

    public function testALinkTokenIsKeptAsAKeyedHashFoundByItAndUsedOnce(): void
    {
        $codes = $this->codes();
        $issued = $codes->issue(self::PURPOSE, 'ann@example.com', 6, 600, 5, true);
        $token = $issued->getLinkToken();
        self::assertIsString($token);

        $row = $this->row($issued->getChallengeId());
        $hasher = Bootstrap::getObjectManager()->get(KeyedHasherInterface::class);
        self::assertInstanceOf(KeyedHasherInterface::class, $hasher);
        self::assertSame($hasher->hash($issued->getChallengeId() . ':' . $issued->getCode()), $row['code_hash']);
        self::assertSame($hasher->hash(self::PURPOSE . ':' . $token), $row['token_hash']);
        self::assertNotContains($issued->getCode(), $row);
        self::assertNotContains($token, $row);

        self::assertSame(VerificationStatus::Verified, $codes->checkLinkToken(self::PURPOSE, $token)->getStatus());
        self::assertSame(VerificationStatus::Verified, $codes->verifyLinkToken(self::PURPOSE, $token)->getStatus());
        self::assertSame(VerificationStatus::Unknown, $codes->verifyLinkToken(self::PURPOSE, $token)->getStatus());
    }

    public function testIssuingAgainStopsTheEarlierCodeOfTheSamePurposeAndSubjectOnly(): void
    {
        $codes = $this->codes();
        $earlier = $codes->issue(self::PURPOSE, 'ann@example.com', 6, 600, 5, false);
        $otherSubject = $codes->issue(self::PURPOSE, 'bob@example.com', 6, 600, 5, false);
        $later = $codes->issue(self::PURPOSE, 'ann@example.com', 6, 600, 5, false);

        self::assertSame(
            [VerificationStatus::Unknown, VerificationStatus::Verified, VerificationStatus::Verified],
            [
                $codes->verify($earlier->getChallengeId(), $earlier->getCode())->getStatus(),
                $codes->verify($otherSubject->getChallengeId(), $otherSubject->getCode())->getStatus(),
                $codes->verify($later->getChallengeId(), $later->getCode())->getStatus(),
            ]
        );
    }

    public function testInvalidatingStopsTheUnusedCodesOfThePurposeAndSubjectOnly(): void
    {
        $codes = $this->codes();
        $invalidated = $codes->issue(self::PURPOSE, 'ann@example.com', 6, 600, 5, false);
        $otherSubject = $codes->issue(self::PURPOSE, 'bob@example.com', 6, 600, 5, false);

        $codes->invalidate(self::PURPOSE, 'ann@example.com');

        self::assertSame(
            [VerificationStatus::Unknown, VerificationStatus::Verified],
            [
                $codes->verify($invalidated->getChallengeId(), $invalidated->getCode())->getStatus(),
                $codes->verify($otherSubject->getChallengeId(), $otherSubject->getCode())->getStatus(),
            ]
        );
    }

    public function testAChallengeIdIsKeptOnlyOnce(): void
    {
        $codes = $this->codes(['secrets' => new SameChallengeIdGenerator()]);
        $codes->issue(self::PURPOSE, 'ann@example.com', 6, 600, 5, false);

        $this->expectException(DuplicateException::class);

        $codes->issue(self::PURPOSE, 'bob@example.com', 6, 600, 5, false);
    }

    /**
     * The service the container builds, on the test's clock
     *
     * @param array<string, object> $arguments Further constructor arguments to replace
     * @return VerificationCodesInterface
     */
    private function codes(array $arguments = []): VerificationCodesInterface
    {
        $codes = Bootstrap::getObjectManager()->create(
            VerificationCodesInterface::class,
            ['clock' => $this->clock] + $arguments
        );
        self::assertInstanceOf(VerificationCodesInterface::class, $codes);

        return $codes;
    }

    /**
     * @param string $challengeId
     * @return array<mixed>
     */
    private function row(string $challengeId): array
    {
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        self::assertInstanceOf(ResourceConnection::class, $resource);
        $connection = $resource->getConnection();
        $row = $connection->fetchRow(
            $connection->select()
                ->from($resource->getTableName(CodeStore::TABLE))
                ->where('challenge_id = ?', $challengeId)
        );
        self::assertIsArray($row);

        return $row;
    }
}
