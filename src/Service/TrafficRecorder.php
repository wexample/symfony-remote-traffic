<?php

namespace Wexample\SymfonyRemoteTraffic\Service;

use DateTimeZone;
use Doctrine\DBAL\Exception as DatabaseException;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\UuidV7;
use Symfony\Contracts\Service\ResetInterface;
use Wexample\PhpRemote\Class\RemoteCall;
use Wexample\SymfonyRemoteTraffic\DependencyInjection\WexampleSymfonyRemoteTrafficExtension;
use Wexample\SymfonyRemoteTraffic\Entity\TrafficCall;
use Wexample\SymfonySecurity\Log\SecretMasker;

/**
 * Keeps the calls the remotes report, a row each — those to a host the app
 * leaves out (`excluded_hosts`) excepted, and none while it is turned off.
 *
 * They wait in memory and are written together, once what made them is over
 * — a response sent, a command ended, a message handled — or when BUFFER_SIZE
 * of them wait: a request is not slowed by the trace of its own calls, and a
 * long import does not hold them all. A call told after that — an answer let
 * go late, with the exception that carried it — is written at once: nothing
 * comes after it to write it.
 *
 * Written through the connection rather than the entity manager: a call is
 * recorded around someone else's work, whose manager is neither flushed nor
 * depended on. And a row that cannot be written never fails that work: it is
 * logged and let go. For the same reason nothing is written while that work
 * holds a transaction open — a row would share its fate, and one refused
 * would take it down with it on PostgreSQL —, short of BUFFER_LIMIT calls
 * waiting, which no memory should be asked to hold.
 */
class TrafficRecorder implements ResetInterface
{
    public const int BUFFER_SIZE = 50;

    public const int BUFFER_LIMIT = 1000;

    /** @var list<RemoteCall> */
    private array $buffer = [];

    /** Whether what made the calls is over, until a worker serves the next. */
    private bool $over = false;

    /** What the host of a call left out matches; null when none is. */
    private readonly ?string $excludedPattern;

    /**
     * @param list<string> $excludedHosts each as the `host` column reads it, `*` standing for anything
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SecretMasker $masker,
        private readonly LoggerInterface $logger,
        #[Autowire('%'.WexampleSymfonyRemoteTrafficExtension::PARAMETER_ENABLED.'%')]
        private readonly bool $enabled = true,
        #[Autowire('%'.WexampleSymfonyRemoteTrafficExtension::PARAMETER_EXCLUDED_HOSTS.'%')]
        array $excludedHosts = [],
    ) {
        $this->excludedPattern = [] === $excludedHosts ? null : '/^(?:'.implode('|', array_map(
            static fn (string $host): string => str_replace('\\*', '.*', preg_quote($host, '/')),
            $excludedHosts
        )).')$/i';
    }

    public function record(RemoteCall $call): void
    {
        if (! $this->enabled || (null !== $this->excludedPattern && 1 === preg_match($this->excludedPattern, $call->getHost()))) {
            return;
        }

        $this->buffer[] = $call;

        if ($this->over) {
            $this->write();
        } elseif (count($this->buffer) >= self::BUFFER_SIZE && $this->mayWrite()) {
            $this->write();
        }
    }

    /**
     * Writes what waits, what made the calls being over.
     */
    public function flush(): void
    {
        $this->write();
        $this->over = true;
    }

    /**
     * What a request left waiting is written before the next one a worker serves.
     */
    public function reset(): void
    {
        $this->write();
        $this->over = false;
    }

    /**
     * Whether the calls may be written in the middle of the work that makes
     * them: not inside a transaction of its own, unless too many wait.
     */
    private function mayWrite(): bool
    {
        return count($this->buffer) >= self::BUFFER_LIMIT || ! $this->entityManager->getConnection()->isTransactionActive();
    }

    private function write(): void
    {
        $calls = $this->buffer;
        $this->buffer = [];

        if ([] === $calls) {
            return;
        }

        $metadata = $this->entityManager->getClassMetadata(TrafficCall::class);
        $column = $metadata->getColumnName(...);
        $connection = $this->entityManager->getConnection();

        try {
            foreach ($calls as $call) {
                $connection->insert(
                    $metadata->getTableName(),
                    [
                        // Made from the time of the call: the rows of a same second read in the order the
                        // calls were made, whenever each was told.
                        $column('id') => new UuidV7(UuidV7::generate($call->startedAt)),
                        $column('remoteKey') => null === $call->remoteKey ? null : mb_substr($call->remoteKey, 0, 128),
                        $column('method') => mb_substr($call->method, 0, 16),
                        $column('host') => mb_substr($call->getHost(), 0, 255),
                        // What RemoteCall could not tell a secret from, the app's maskers may.
                        $column('url') => $this->masker->mask($call->url),
                        $column('statusCode') => $call->statusCode,
                        $column('failed') => $call->isFailure(),
                        $column('durationMs') => (int) round($call->duration),
                        $column('sentBytes') => $call->sentBytes,
                        $column('receivedBytes') => $call->receivedBytes,
                        $column('startedAt') => $call->startedAt->setTimezone(new DateTimeZone('UTC')),
                        $column('error') => null === $call->error ? null : $this->masker->mask($call->error),
                        $column('excerpt') => null === $call->excerpt ? null : $this->masker->mask($call->excerpt),
                    ],
                    [
                        $column('id') => UuidType::NAME,
                        $column('failed') => Types::BOOLEAN,
                        $column('startedAt') => Types::DATETIME_IMMUTABLE,
                    ]
                );
            }
        } catch (DatabaseException $exception) {
            // The table missing, the connection lost: the calls are not worth what they were made for.
            $this->logger->error('The traffic of the remotes could not be kept: {message}', [
                'message' => $exception->getMessage(),
                'calls' => count($calls),
            ]);
        }
    }
}
