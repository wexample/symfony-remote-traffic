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

    /**
     * The latest calls, the last started first — of all time, or of those
     * started from $from and before $to.
     *
     * @param string|null $remoteKey of one remote; `` for the requests no remote claims
     *
     * @return list<TrafficCall>
     */
    public function findRecent(
        int $limit,
        ?string $remoteKey = null,
        bool $failedOnly = false,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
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

        if (null !== $from) {
            $builder->andWhere('call.startedAt >= :from')->setParameter('from', self::toUtc($from), Types::DATETIME_IMMUTABLE);
        }

        if (null !== $to) {
            $builder->andWhere('call.startedAt < :to')->setParameter('to', self::toUtc($to), Types::DATETIME_IMMUTABLE);
        }

        return $builder->getQuery()->getResult();
    }

    /**
     * What each remote was asked at each host since $from, the most asked first.
     *
     * @param string|null $remoteKey of one remote; `` for the requests no remote claims
     *
     * @return list<TrafficSummary>
     */
    public function summarize(
        DateTimeImmutable $from,
        ?DateTimeImmutable $to = null,
        ?string $remoteKey = null,
    ): array {
        return $this->summarizeBy(true, $from, $to, $remoteKey);
    }

    /**
     * What each remote was asked since $from, every host it has together, the
     * most asked first.
     *
     * @return list<TrafficSummary>
     */
    public function summarizePerRemote(
        DateTimeImmutable $from,
        ?DateTimeImmutable $to = null,
    ): array {
        return $this->summarizeBy(false, $from, $to);
    }

    /**
     * @return list<TrafficSummary>
     */
    private function summarizeBy(
        bool $byHost,
        DateTimeImmutable $from,
        ?DateTimeImmutable $to,
        ?string $remoteKey = null,
    ): array {
        $metadata = $this->getClassMetadata();
        $column = $metadata->getColumnName(...);
        $parameters = ['failed' => true, 'from' => self::toUtc($from), 'to' => self::toUtc($to ?? new DateTimeImmutable('+1 second'))];
        $remote = match ($remoteKey) {
            null => '',
            '' => ' AND '.$column('remoteKey').' IS NULL',
            default => ' AND '.$column('remoteKey').' = :remote',
        };

        if (! in_array($remoteKey, [null, ''], true)) {
            $parameters['remote'] = $remoteKey;
        }

        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT '.$column('remoteKey').' AS remote_key, MIN('.$column('host').') AS host,'
            .' COUNT(DISTINCT '.$column('host').') AS hosts, COUNT(*) AS calls,'
            .' SUM(CASE WHEN '.$column('failed').' = :failed THEN 1 ELSE 0 END) AS failures,'
            .' AVG('.$column('durationMs').') AS average_duration, MAX('.$column('durationMs').') AS max_duration,'
            .' SUM('.$column('sentBytes').') AS sent_bytes, SUM('.$column('receivedBytes').') AS received_bytes,'
            .' MAX('.$column('startedAt').') AS last_call_at'
            .' FROM '.$metadata->getTableName()
            .' WHERE '.$column('startedAt').' >= :from AND '.$column('startedAt').' < :to'.$remote
            .' GROUP BY '.$column('remoteKey').($byHost ? ', '.$column('host') : '')
            .' ORDER BY calls DESC, host ASC',
            $parameters,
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
            (int) $row['hosts'],
        ), $rows);
    }

    /**
     * The calls and those that failed, per hour (`Y-m-d H`, UTC), of every
     * remote or of one: what a chart of the traffic draws.
     *
     * @param string|null $remoteKey of one remote; `` for the requests no remote claims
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
            .match ($remoteKey) {
                null => '',
                '' => ' AND '.$column('remoteKey').' IS NULL',
                default => ' AND '.$column('remoteKey').' = :remote',
            }
            .' GROUP BY '.$hour.' ORDER BY hour ASC',
            ['failed' => true, 'from' => self::toUtc($from), 'to' => self::toUtc($to)] + (in_array($remoteKey, [null, ''], true) ? [] : ['remote' => $remoteKey]),
            ['failed' => Types::BOOLEAN, 'from' => Types::DATETIME_IMMUTABLE, 'to' => Types::DATETIME_IMMUTABLE]
        );

        $hours = [];

        foreach ($rows as $row) {
            $hours[$row['hour']] = ['calls' => (int) $row['calls'], 'failures' => (int) $row['failures']];
        }

        return $hours;
    }

    /**
     * The calls per hour (`Y-m-d H`, UTC) of each remote, by its key — `` for
     * the requests no remote claims: the trend drawn beside each remote.
     *
     * @return array<string, array<string, int>>
     */
    public function countPerHourPerRemote(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): array {
        $metadata = $this->getClassMetadata();
        $column = $metadata->getColumnName(...);
        // The date written out and cut: the same SQL on PostgreSQL and SQLite.
        $hour = 'SUBSTR(CAST('.$column('startedAt').' AS VARCHAR(19)), 1, 13)';

        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT '.$column('remoteKey').' AS remote_key, '.$hour.' AS hour, COUNT(*) AS calls'
            .' FROM '.$metadata->getTableName()
            .' WHERE '.$column('startedAt').' >= :from AND '.$column('startedAt').' < :to'
            .' GROUP BY '.$column('remoteKey').', '.$hour,
            ['from' => self::toUtc($from), 'to' => self::toUtc($to)],
            ['from' => Types::DATETIME_IMMUTABLE, 'to' => Types::DATETIME_IMMUTABLE]
        );

        $hours = [];

        foreach ($rows as $row) {
            $hours[(string) $row['remote_key']][$row['hour']] = (int) $row['calls'];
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
