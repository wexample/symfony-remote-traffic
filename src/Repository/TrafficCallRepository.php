<?php

namespace Wexample\SymfonyRemoteTraffic\Repository;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Types\Types;
use Wexample\SymfonyHelpers\Repository\AbstractRepository;
use Wexample\SymfonyRemoteTraffic\Class\TrafficSummary;
use Wexample\SymfonyRemoteTraffic\Entity\TrafficCall;
use Wexample\SymfonyRemoteTraffic\Entity\Traits\Manipulator\TrafficCallEntityManipulatorTrait;

/**
 * The calls are written by TrafficRecorder, through the connection. What reads
 * them, sums them up and lets them expire is here.
 *
 * @method TrafficCall|null find($id, $lockMode = null, $lockVersion = null)
 */
class TrafficCallRepository extends AbstractRepository
{
    use TrafficCallEntityManipulatorTrait;

    private const string DATE_FORMAT = 'Y-m-d H:i:s';

    /**
     * The latest calls, the last started first.
     *
     * @param string|null $remoteKey of one remote; `` for the requests no remote claims
     *
     * @return list<TrafficCall>
     */
    public function findRecent(
        int $limit,
        ?string $remoteKey = null,
        bool $failedOnly = false,
    ): array {
        $builder = $this->createQueryBuilder('call')
            // The id of a row is made at its writing, in order: it tells apart two calls of the same second.
            ->orderBy('call.startedAt', 'DESC')
            ->addOrderBy('call.id', 'DESC')
            ->setMaxResults($limit);

        if ('' === $remoteKey) {
            $builder->andWhere('call.remoteKey IS NULL');
        } elseif (null !== $remoteKey) {
            $builder->andWhere('call.remoteKey = :remote')->setParameter('remote', $remoteKey);
        }

        if ($failedOnly) {
            $builder->andWhere('call.failed = true');
        }

        return $builder->getQuery()->getResult();
    }

    /**
     * What each remote was asked at each host since $from, the most asked first.
     *
     * @return list<TrafficSummary>
     */
    public function summarize(
        DateTimeImmutable $from,
        ?DateTimeImmutable $to = null,
    ): array {
        $metadata = $this->getClassMetadata();
        $column = $metadata->getColumnName(...);

        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT '.$column('remoteKey').' AS remote_key, '.$column('host').' AS host, COUNT(*) AS calls,'
            .' SUM(CASE WHEN '.$column('failed').' = :failed THEN 1 ELSE 0 END) AS failures,'
            .' AVG('.$column('durationMs').') AS average_duration, MAX('.$column('durationMs').') AS max_duration,'
            .' SUM('.$column('sentBytes').') AS sent_bytes, SUM('.$column('receivedBytes').') AS received_bytes,'
            .' MAX('.$column('startedAt').') AS last_call_at'
            .' FROM '.$metadata->getTableName()
            .' WHERE '.$column('startedAt').' >= :from AND '.$column('startedAt').' < :to'
            .' GROUP BY '.$column('remoteKey').', '.$column('host')
            .' ORDER BY calls DESC, host ASC',
            ['failed' => true, 'from' => self::toUtc($from), 'to' => self::toUtc($to ?? new DateTimeImmutable('+1 second'))],
            ['failed' => Types::BOOLEAN, 'from' => Types::DATETIME_IMMUTABLE, 'to' => Types::DATETIME_IMMUTABLE]
        );

        return array_map(static fn (array $row): TrafficSummary => new TrafficSummary(
            $row['remote_key'],
            $row['host'],
            (int) $row['calls'],
            (int) $row['failures'],
            (int) round((float) $row['average_duration']),
            (int) $row['max_duration'],
            (int) $row['sent_bytes'],
            (int) $row['received_bytes'],
            new DateTimeImmutable($row['last_call_at'], new DateTimeZone('UTC')),
        ), $rows);
    }

    /**
     * The calls and those that failed, per hour (`Y-m-d H`, UTC), of every
     * remote or of one: what a chart of the traffic draws.
     *
     * @return array<string, array{calls: int, failures: int}>
     */
    public function countPerHour(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?string $remoteKey = null,
    ): array {
        $metadata = $this->getClassMetadata();
        $column = $metadata->getColumnName(...);
        // The date written out and cut: the same SQL on PostgreSQL and SQLite.
        $hour = 'SUBSTR(CAST('.$column('startedAt').' AS VARCHAR(19)), 1, 13)';

        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT '.$hour.' AS hour, COUNT(*) AS calls,'
            .' SUM(CASE WHEN '.$column('failed').' = :failed THEN 1 ELSE 0 END) AS failures'
            .' FROM '.$metadata->getTableName()
            .' WHERE '.$column('startedAt').' >= :from AND '.$column('startedAt').' < :to'
            .(null === $remoteKey ? '' : ' AND '.$column('remoteKey').' = :remote')
            .' GROUP BY '.$hour.' ORDER BY hour ASC',
            ['failed' => true, 'from' => self::toUtc($from), 'to' => self::toUtc($to)] + (null === $remoteKey ? [] : ['remote' => $remoteKey]),
            ['failed' => Types::BOOLEAN, 'from' => Types::DATETIME_IMMUTABLE, 'to' => Types::DATETIME_IMMUTABLE]
        );

        $hours = [];

        foreach ($rows as $row) {
            $hours[$row['hour']] = ['calls' => (int) $row['calls'], 'failures' => (int) $row['failures']];
        }

        return $hours;
    }

    /**
     * @return int the calls deleted
     */
    public function deleteBefore(DateTimeImmutable $date): int
    {
        $metadata = $this->getClassMetadata();

        return (int) $this->getEntityManager()->getConnection()->executeStatement(
            'DELETE FROM '.$metadata->getTableName().' WHERE '.$metadata->getColumnName('startedAt').' < :date',
            ['date' => self::toUtc($date)],
            ['date' => Types::DATETIME_IMMUTABLE]
        );
    }

    /**
     * The calls are dated in UTC, and a date is compared as it is written.
     */
    private static function toUtc(DateTimeImmutable $date): DateTimeImmutable
    {
        return $date->setTimezone(new DateTimeZone('UTC'));
    }
}
