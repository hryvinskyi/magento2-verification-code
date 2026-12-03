<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\VerificationCode\Test\Unit\Model;

use Hryvinskyi\VerificationCode\Api\Data\IssuedCodeInterface;
use Hryvinskyi\VerificationCode\Api\Data\IssuedCodeInterfaceFactory;
use Hryvinskyi\VerificationCode\Api\Data\VerificationResultInterface;
use Hryvinskyi\VerificationCode\Api\Data\VerificationResultInterfaceFactory;
use Hryvinskyi\VerificationCode\Api\VerificationStatus;
use Hryvinskyi\VerificationCode\Model\Data\IssuedCode;
use Hryvinskyi\VerificationCode\Model\Data\VerificationResult;
use Hryvinskyi\VerificationCode\Model\VerificationCodes;
use Hryvinskyi\VerificationCode\Test\Unit\Fake\ClockFake;
use Hryvinskyi\VerificationCode\Test\Unit\Fake\CodeStoreFake;
use Hryvinskyi\VerificationCode\Test\Unit\Fake\HasherFake;
use Hryvinskyi\VerificationCode\Test\Unit\Fake\SecretGeneratorFake;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What a code and a link token answer: a right code once, a wrong one counted down to the last allowed entry, an
 * expired or spent one refused without being compared, and a link token that is checked without being used up
 */
class VerificationCodesTest extends TestCase
{
    private const NOW = '2026-12-02 10:00:00';
    private const PURPOSE = 'sign_in';
    private const SUBJECT = 'ann@example.com';

    /** The code the generator fake draws for six digits */
    private const CODE = '012345';

    /**
     * @var ClockFake
     */
    private ClockFake $clock;

    /**
     * @var CodeStoreFake
     */
    private CodeStoreFake $store;

    /**
     * @var HasherFake
     */
    private HasherFake $hasher;

    /**
     * @var VerificationCodes
     */
    private VerificationCodes $codes;

    protected function setUp(): void
    {
        $this->clock = new ClockFake($this->at(0));
        $this->store = new CodeStoreFake();
        $this->hasher = new HasherFake();

        $issuedCodes = $this->createMock(IssuedCodeInterfaceFactory::class);
        $issuedCodes->method('create')->willReturnCallback(
            static function (array $data): IssuedCodeInterface {
                /** @var array{challengeId: string, code: string, linkToken: ?string, expiresAt: \DateTimeImmutable} $data */
                return new IssuedCode(...$data);
            }
        );
        $results = $this->createMock(VerificationResultInterfaceFactory::class);
        $results->method('create')->willReturnCallback(
            static function (array $data): VerificationResultInterface {
                /** @var array{status: VerificationStatus, subject: ?string, attemptsLeft: int} $data */
                return new VerificationResult(...$data);
            }
        );

        $this->codes = new VerificationCodes(
            $this->store,
            $this->hasher,
            new SecretGeneratorFake(),
            $this->clock,
            $issuedCodes,
            $results
        );
    }

    public function testTheRightCodeIsVerifiedForItsSubjectBeforeItsLifetimeEnds(): void
    {
        $issued = $this->issue();

        self::assertSame(self::CODE, $issued->getCode());
        self::assertNull($issued->getLinkToken());
        self::assertEquals($this->at(600), $issued->getExpiresAt());
        self::assertSame(
            [VerificationStatus::Verified, self::SUBJECT, 0],
            $this->answer($this->codes->verify($issued->getChallengeId(), self::CODE))
        );
    }

    public function testSpacesInTheEnteredCodeAreIgnored(): void
    {
        $issued = $this->issue();

        self::assertSame(
            VerificationStatus::Verified,
            $this->codes->verify($issued->getChallengeId(), ' 012 345 ')->getStatus()
        );
    }

    /**
     * @param string $entered
     */
    #[DataProvider('notTheCode')]
    public function testAnEntryThatIsNotExactlyTheCodeIsWrongAndCounted(string $entered): void
    {
        $issued = $this->issue();

        self::assertSame(
            [VerificationStatus::Wrong, null, 4],
            $this->answer($this->codes->verify($issued->getChallengeId(), $entered))
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function notTheCode(): array
    {
        return [
            'the code with a letter among its digits' => ['0123a45'],
            'the code with one digit more' => ['0123456'],
            'the code without its last digit' => ['01234'],
        ];
    }

    public function testWrongEntriesCountDownToZeroAndTheNextEntryIsExhaustedWithoutBeingCompared(): void
    {
        $issued = $this->issue();

        $answers = [];
        for ($entry = 1; $entry <= 5; $entry++) {
            $answers[] = $this->answer($this->codes->verify($issued->getChallengeId(), '999999'));
        }
        $compared = count($this->hasher->compared);
        $answers[] = $this->answer($this->codes->verify($issued->getChallengeId(), self::CODE));

        self::assertSame(
            [
                [VerificationStatus::Wrong, null, 4],
                [VerificationStatus::Wrong, null, 3],
                [VerificationStatus::Wrong, null, 2],
                [VerificationStatus::Wrong, null, 1],
                [VerificationStatus::Wrong, null, 0],
                [VerificationStatus::Exhausted, null, 0],
            ],
            $answers
        );
        self::assertCount($compared, $this->hasher->compared);
    }

    public function testTheRightCodeOnTheLastAllowedEntryIsVerified(): void
    {
        $issued = $this->issue();
        for ($entry = 1; $entry <= 4; $entry++) {
            $this->codes->verify($issued->getChallengeId(), '999999');
        }

        self::assertSame(
            VerificationStatus::Verified,
            $this->codes->verify($issued->getChallengeId(), self::CODE)->getStatus()
        );
    }

    /**
     * @param int $secondsAfterIssue
     * @param VerificationStatus $status
     */
    #[DataProvider('momentsAroundTheEndOfTheLifetime')]
    public function testTheRightCodeExpiresAtTheEndOfItsLifetime(
        int $secondsAfterIssue,
        VerificationStatus $status
    ): void {
        $issued = $this->issue();
        $this->clock->now = $this->at($secondsAfterIssue);

        self::assertSame($status, $this->codes->verify($issued->getChallengeId(), self::CODE)->getStatus());
    }

    /**
     * @return array<string, array{int, VerificationStatus}>
     */
    public static function momentsAroundTheEndOfTheLifetime(): array
    {
        return [
            'one second before the lifetime ends' => [599, VerificationStatus::Verified],
            'the moment the lifetime ends' => [600, VerificationStatus::Expired],
        ];
    }

    public function testAChallengeNobodyIssuedIsUnknown(): void
    {
        self::assertSame(
            [VerificationStatus::Unknown, null, 0],
            $this->answer($this->codes->verify('challenge-404', self::CODE))
        );
    }

    public function testAVerifiedCodeIsUnknownTheSecondTime(): void
    {
        $issued = $this->issue();
        $this->codes->verify($issued->getChallengeId(), self::CODE);

        self::assertSame(
            VerificationStatus::Unknown,
            $this->codes->verify($issued->getChallengeId(), self::CODE)->getStatus()
        );
    }

    public function testWhenAnotherRequestTakesTheLastEntryTheCodeIsExhaustedWithoutBeingCompared(): void
    {
        $issued = $this->issue();
        $this->store->anotherRequestTakesTheLastEntry = true;

        self::assertSame(
            VerificationStatus::Exhausted,
            $this->codes->verify($issued->getChallengeId(), self::CODE)->getStatus()
        );
        self::assertSame([], $this->hasher->compared);
    }

    public function testWhenAnotherRequestUsesTheRightCodeFirstItIsUnknown(): void
    {
        $issued = $this->issue();
        $this->store->anotherRequestUsesTheCodeFirst = true;

        self::assertSame(
            [VerificationStatus::Unknown, null, 0],
            $this->answer($this->codes->verify($issued->getChallengeId(), self::CODE))
        );
    }

    public function testCheckingALiveLinkTokenDoesNotUseItUp(): void
    {
        $token = $this->issueWithLinkToken();

        $first = $this->codes->checkLinkToken(self::PURPOSE, $token);
        $second = $this->codes->checkLinkToken(self::PURPOSE, $token);

        self::assertSame([VerificationStatus::Verified, self::SUBJECT, 0], $this->answer($first));
        self::assertSame([VerificationStatus::Verified, self::SUBJECT, 0], $this->answer($second));
        self::assertSame(
            VerificationStatus::Verified,
            $this->codes->verify('challenge-1', self::CODE)->getStatus()
        );
    }

    public function testVerifyingALinkTokenUsesItAndItsCodeUp(): void
    {
        $token = $this->issueWithLinkToken();

        self::assertSame(
            [VerificationStatus::Verified, self::SUBJECT, 0],
            $this->answer($this->codes->verifyLinkToken(self::PURPOSE, $token))
        );
        self::assertSame(
            VerificationStatus::Unknown,
            $this->codes->verifyLinkToken(self::PURPOSE, $token)->getStatus()
        );
        self::assertSame(
            VerificationStatus::Unknown,
            $this->codes->checkLinkToken(self::PURPOSE, $token)->getStatus()
        );
        self::assertSame(
            VerificationStatus::Unknown,
            $this->codes->verify('challenge-1', self::CODE)->getStatus()
        );
    }

    public function testALinkTokenIsUnknownForAnotherPurpose(): void
    {
        $token = $this->issueWithLinkToken();

        self::assertSame(
            VerificationStatus::Unknown,
            $this->codes->verifyLinkToken('newsletter', $token)->getStatus()
        );
        self::assertSame(
            VerificationStatus::Verified,
            $this->codes->verifyLinkToken(self::PURPOSE, $token)->getStatus()
        );
    }

    public function testALinkTokenExpiresWithItsCode(): void
    {
        $token = $this->issueWithLinkToken();
        $this->clock->now = $this->at(600);

        self::assertSame(
            VerificationStatus::Expired,
            $this->codes->checkLinkToken(self::PURPOSE, $token)->getStatus()
        );
        self::assertSame(
            VerificationStatus::Expired,
            $this->codes->verifyLinkToken(self::PURPOSE, $token)->getStatus()
        );
    }

    public function testALinkTokenStillWorksWhenEveryEntryOfItsCodeIsSpent(): void
    {
        $token = $this->issueWithLinkToken();
        for ($entry = 1; $entry <= 5; $entry++) {
            $this->codes->verify('challenge-1', '999999');
        }

        self::assertSame(
            VerificationStatus::Verified,
            $this->codes->verifyLinkToken(self::PURPOSE, $token)->getStatus()
        );
    }

    public function testWhenAnotherRequestUsesTheLinkTokenFirstItIsUnknown(): void
    {
        $token = $this->issueWithLinkToken();
        $this->store->anotherRequestUsesTheCodeFirst = true;

        self::assertSame(
            VerificationStatus::Unknown,
            $this->codes->verifyLinkToken(self::PURPOSE, $token)->getStatus()
        );
    }

    public function testTheSmallestAndLargestAllowedArgumentsAreAccepted(): void
    {
        $issued = $this->codes->issue(str_repeat('p', 64), str_repeat('s', 255), 8, 60, 1, false);

        self::assertSame('01234567', $issued->getCode());
        self::assertEquals($this->at(60), $issued->getExpiresAt());
        self::assertCount(1, $this->store->rows);
    }

    /**
     * @param string $purpose
     * @param string $subject
     * @param int $digits
     * @param int $lifetimeSeconds
     * @param int $maxAttempts
     */
    #[DataProvider('argumentsOutsideTheirRange')]
    public function testAnArgumentOutsideItsRangeIsRefusedAndNothingIsKept(
        string $purpose,
        string $subject,
        int $digits,
        int $lifetimeSeconds,
        int $maxAttempts
    ): void {
        try {
            $this->codes->issue($purpose, $subject, $digits, $lifetimeSeconds, $maxAttempts, true);
            self::fail('A code was issued with an argument outside its range.');
        } catch (\InvalidArgumentException) {
            self::assertSame([], $this->store->rows);
        }
    }

    /**
     * @return array<string, array{string, string, int, int, int}>
     */
    public static function argumentsOutsideTheirRange(): array
    {
        return [
            'five digits' => [self::PURPOSE, self::SUBJECT, 5, 600, 5],
            'nine digits' => [self::PURPOSE, self::SUBJECT, 9, 600, 5],
            'a lifetime under a minute' => [self::PURPOSE, self::SUBJECT, 6, 59, 5],
            'no entry allowed' => [self::PURPOSE, self::SUBJECT, 6, 600, 0],
            'an empty purpose' => ['', self::SUBJECT, 6, 600, 5],
            'a purpose of 65 characters' => [str_repeat('p', 65), self::SUBJECT, 6, 600, 5],
            'an empty subject' => [self::PURPOSE, '', 6, 600, 5],
            'a subject of 256 characters' => [self::PURPOSE, str_repeat('s', 256), 6, 600, 5],
        ];
    }

    /**
     * Issue a six-digit code for ten minutes and five entries, with no link token
     *
     * @return IssuedCodeInterface
     */
    private function issue(): IssuedCodeInterface
    {
        return $this->codes->issue(self::PURPOSE, self::SUBJECT, 6, 600, 5, false);
    }

    /**
     * Issue a six-digit code for ten minutes and five entries, with a link token
     *
     * @return string The link token
     */
    private function issueWithLinkToken(): string
    {
        $token = $this->codes->issue(self::PURPOSE, self::SUBJECT, 6, 600, 5, true)->getLinkToken();
        self::assertIsString($token);

        return $token;
    }

    /**
     * @param VerificationResultInterface $result
     * @return array{VerificationStatus, string|null, int}
     */
    private function answer(VerificationResultInterface $result): array
    {
        return [$result->getStatus(), $result->getSubject(), $result->getAttemptsLeft()];
    }

    /**
     * @param int $seconds Seconds after the moment the tests issue their codes
     * @return \DateTimeImmutable
     */
    private function at(int $seconds): \DateTimeImmutable
    {
        return (new \DateTimeImmutable(self::NOW, new \DateTimeZone('UTC')))->modify('+' . $seconds . ' seconds');
    }
}
