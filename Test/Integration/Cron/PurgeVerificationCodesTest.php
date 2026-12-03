<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\VerificationCode\Test\Integration\Cron;

use Hryvinskyi\VerificationCode\Api\VerificationCodesInterface;
use Hryvinskyi\VerificationCode\Api\VerificationStatus;
use Hryvinskyi\VerificationCode\Cron\PurgeVerificationCodes;
use Hryvinskyi\VerificationCode\Model\ResourceModel\CodeStore;
use Hryvinskyi\VerificationCode\Test\Integration\Fake\SettableUtcClock;
use Magento\Framework\App\ResourceConnection;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * The daily purge on the real table: a code that expired, or was used, more than a day ago is deleted; one that
 * expired or was used exactly a day ago, and one still live, are kept
 */
#[DbIsolation(true)]
class PurgeVerificationCodesTest extends TestCase
{
    private const NOW = '2026-12-02 10:00:00';
    private const PURPOSE = 'hryvinskyi_verification_code_test';
    private const DAY = 86400;
    private const THREE_DAYS = 259200;

    public function testCodesDeadForMoreThanADayAreDeletedAndTheRestKept(): void
    {
        $clock = new SettableUtcClock(new \DateTimeImmutable(self::NOW, new \DateTimeZone('UTC')));
        $codes = Bootstrap::getObjectManager()->create(VerificationCodesInterface::class, ['clock' => $clock]);
        self::assertInstanceOf(VerificationCodesInterface::class, $codes);

        $clock->setTo(self::NOW, -self::DAY - 600 - 1);
        $expiredADayAndASecondAgo = $codes->issue(self::PURPOSE, 'a@example.com', 6, 600, 5, false);
        $clock->setTo(self::NOW, -self::DAY - 600);
        $expiredExactlyADayAgo = $codes->issue(self::PURPOSE, 'b@example.com', 6, 600, 5, false);
        $clock->setTo(self::NOW, -2 * self::DAY);
        $usedADayAndASecondAgo = $codes->issue(self::PURPOSE, 'c@example.com', 6, self::THREE_DAYS, 5, false);
        $usedExactlyADayAgo = $codes->issue(self::PURPOSE, 'd@example.com', 6, self::THREE_DAYS, 5, false);
        $live = $codes->issue(self::PURPOSE, 'e@example.com', 6, self::THREE_DAYS, 5, false);
        $clock->setTo(self::NOW, -self::DAY - 1);
        self::assertSame(
            VerificationStatus::Verified,
            $codes->verify($usedADayAndASecondAgo->getChallengeId(), $usedADayAndASecondAgo->getCode())->getStatus()
        );
        $clock->setTo(self::NOW, -self::DAY);
        self::assertSame(
            VerificationStatus::Verified,
            $codes->verify($usedExactlyADayAgo->getChallengeId(), $usedExactlyADayAgo->getCode())->getStatus()
        );

        $clock->setTo(self::NOW);
        $purge = Bootstrap::getObjectManager()->create(PurgeVerificationCodes::class, ['clock' => $clock]);
        self::assertInstanceOf(PurgeVerificationCodes::class, $purge);
        $purge->execute();

        self::assertEqualsCanonicalizing(
            [
                $expiredExactlyADayAgo->getChallengeId(),
                $usedExactlyADayAgo->getChallengeId(),
                $live->getChallengeId(),
            ],
            $this->remaining([
                $expiredADayAndASecondAgo->getChallengeId(),
                $expiredExactlyADayAgo->getChallengeId(),
                $usedADayAndASecondAgo->getChallengeId(),
                $usedExactlyADayAgo->getChallengeId(),
                $live->getChallengeId(),
            ])
        );
    }

    /**
     * Which of the challenges are still in the table
     *
     * @param list<string> $challengeIds
     * @return list<mixed>
     */
    private function remaining(array $challengeIds): array
    {
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        self::assertInstanceOf(ResourceConnection::class, $resource);
        $connection = $resource->getConnection();

        return array_values($connection->fetchCol(
            $connection->select()
                ->from($resource->getTableName(CodeStore::TABLE), ['challenge_id'])
                ->where('challenge_id IN (?)', $challengeIds)
        ));
    }
}
