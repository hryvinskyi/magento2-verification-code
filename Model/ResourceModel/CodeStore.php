<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\VerificationCode\Model\ResourceModel;

use Hryvinskyi\VerificationCode\Model\CodeStoreInterface;
use Hryvinskyi\VerificationCode\Model\StoredCode;
use Hryvinskyi\VerificationCode\Model\StoredCodeFactory;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;

/**
 * Keeps issued codes as rows of the verification code table
 *
 * Counting an entry and using a code are single conditional UPDATE statements, so the database, not the request,
 * decides which of two racing requests changed the row. Times are UTC date-times, to the second.
 */
class CodeStore implements CodeStoreInterface
{
    public const TABLE = 'hryvinskyi_verification_code';

    private const DATE_FORMAT = 'Y-m-d H:i:s';

    /**
     * @param ResourceConnection $resource
     * @param StoredCodeFactory $storedCodes
     * @param \DateTimeImmutableFactory $dates
     */
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly StoredCodeFactory $storedCodes,
        private readonly \DateTimeImmutableFactory $dates
    ) {
    }

    /**
     * @inheritDoc
     */
    public function add(
        string $challengeId,
        string $purpose,
        string $subject,
        string $codeHash,
        ?string $tokenHash,
        int $maxAttempts,
        \DateTimeImmutable $expiresAt,
        \DateTimeImmutable $now
    ): void {
        $connection = $this->connection();
        $connection->beginTransaction();
        try {
            $this->consumeAll($purpose, $subject, $now);
            $connection->insert($this->table(), [
                'challenge_id' => $challengeId,
                'purpose' => $purpose,
                'subject' => $subject,
                'code_hash' => $codeHash,
                'token_hash' => $tokenHash,
                'attempts' => 0,
                'max_attempts' => $maxAttempts,
                'expires_at' => $this->dateTime($expiresAt),
                'created_at' => $this->dateTime($now),
            ]);
            $connection->commit();
        } catch (\Throwable $exception) {
            $connection->rollBack();
            throw $exception;
        }
    }

    /**
     * @inheritDoc
     */
    public function findByChallenge(string $challengeId): ?StoredCode
    {
        $connection = $this->connection();
        $row = $connection->fetchRow(
            $connection->select()->from($this->table())->where('challenge_id = ?', $challengeId)
        );

        return is_array($row) ? $this->storedCode($row) : null;
    }

    /**
     * @inheritDoc
     */
    public function findByToken(string $purpose, array $tokenHashes): ?StoredCode
    {
        if ($tokenHashes === []) {
            return null;
        }
        $connection = $this->connection();
        $row = $connection->fetchRow(
            $connection->select()
                ->from($this->table())
                ->where('purpose = ?', $purpose)
                ->where('token_hash IN (?)', $tokenHashes)
                ->limit(1)
        );

        return is_array($row) ? $this->storedCode($row) : null;
    }

    /**
     * @inheritDoc
     */
    public function reserveAttempt(int $codeId, \DateTimeImmutable $now): ?int
    {
        $connection = $this->connection();
        $statement = $connection->query(
            sprintf(
                'UPDATE %s SET attempts = attempts + 1'
                . ' WHERE code_id = :code_id AND consumed_at IS NULL'
                . ' AND attempts < max_attempts AND expires_at > :now',
                $connection->quoteIdentifier($this->table())
            ),
            ['code_id' => $codeId, 'now' => $this->dateTime($now)]
        );
        if ($statement->rowCount() !== 1) {
            return null;
        }

        $attempts = $connection->fetchOne(
            $connection->select()->from($this->table(), ['attempts'])->where('code_id = ?', $codeId)
        );

        return is_numeric($attempts) ? (int) $attempts : null;
    }

    /**
     * @inheritDoc
     */
    public function consume(int $codeId, \DateTimeImmutable $now): bool
    {
        return $this->connection()->update(
            $this->table(),
            ['consumed_at' => $this->dateTime($now)],
            ['code_id = ?' => $codeId, 'consumed_at IS NULL']
        ) === 1;
    }

    /**
     * @inheritDoc
     */
    public function consumeAll(string $purpose, string $subject, \DateTimeImmutable $now): void
    {
        $this->connection()->update(
            $this->table(),
            ['consumed_at' => $this->dateTime($now)],
            ['purpose = ?' => $purpose, 'subject = ?' => $subject, 'consumed_at IS NULL']
        );
    }

    /**
     * @inheritDoc
     */
    public function purge(\DateTimeImmutable $before): int
    {
        $connection = $this->connection();
        $moment = $this->dateTime($before);

        return $connection->delete(
            $this->table(),
            $connection->quoteInto('expires_at < ?', $moment)
            . ' OR ' . $connection->quoteInto('consumed_at < ?', $moment)
        );
    }

    /**
     * The stored code a row makes
     *
     * @param array<mixed> $row
     * @return StoredCode
     */
    private function storedCode(array $row): StoredCode
    {
        $consumedAt = $row['consumed_at'] ?? null;

        return $this->storedCodes->create([
            'codeId' => (int) $this->text($row, 'code_id'),
            'subject' => $this->text($row, 'subject'),
            'codeHash' => $this->text($row, 'code_hash'),
            'attempts' => (int) $this->text($row, 'attempts'),
            'maxAttempts' => (int) $this->text($row, 'max_attempts'),
            'expiresAt' => $this->moment($this->text($row, 'expires_at')),
            'consumedAt' => $consumedAt === null ? null : $this->moment($this->text($row, 'consumed_at')),
        ]);
    }

    /**
     * A column's value as text
     *
     * @param array<mixed> $row
     * @param string $column
     * @return string
     * @throws \UnexpectedValueException When the column holds no scalar value
     */
    private function text(array $row, string $column): string
    {
        $value = $row[$column] ?? null;
        if (!is_string($value) && !is_int($value)) {
            throw new \UnexpectedValueException(sprintf(
                'The verification code row has no value in column "%s".',
                $column
            ));
        }

        return (string) $value;
    }

    /**
     * A UTC moment as the table keeps it
     *
     * @param \DateTimeImmutable $moment
     * @return string
     */
    private function dateTime(\DateTimeImmutable $moment): string
    {
        return gmdate(self::DATE_FORMAT, $moment->getTimestamp());
    }

    /**
     * The moment a stored UTC date-time names
     *
     * @param string $dateTime
     * @return \DateTimeImmutable
     */
    private function moment(string $dateTime): \DateTimeImmutable
    {
        return $this->dates->create(['datetime' => $dateTime . '+00:00']);
    }

    /**
     * The connection to the table
     *
     * @return AdapterInterface
     */
    private function connection(): AdapterInterface
    {
        return $this->resource->getConnection();
    }

    /**
     * The table's name, with the installation's table prefix
     *
     * @return string
     */
    private function table(): string
    {
        return $this->resource->getTableName(self::TABLE);
    }
}
