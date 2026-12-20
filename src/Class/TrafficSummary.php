<?php

namespace Wexample\SymfonyRemoteTraffic\Class;

use DateTimeImmutable;

/**
 * What a remote was asked over a period, summed up: at one host, or at every
 * host it has when summed per remote.
 */
final readonly class TrafficSummary
{
    /**
     * @param string|null $remoteKey null for the requests no remote claims
     * @param string      $host      the host asked; the first of them by name when the sum is of several
     * @param int         $hosts     how many hosts the sum is of
     */
    public function __construct(
        public ?string $remoteKey,
        public string $host,
        public int $calls,
        public int $failures,
        public int $averageDurationMs,
        public int $maxDurationMs,
        public int $sentBytes,
        public int $receivedBytes,
        public DateTimeImmutable $lastCallAt,
        public int $hosts = 1,
    ) {
    }

    /**
     * The share of the calls that failed, from 0 to 1.
     */
    public function getFailureRate(): float
    {
        return $this->failures / $this->calls;
    }
}
