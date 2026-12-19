<?php

namespace Wexample\SymfonyRemoteTraffic\Class;

use DateTimeImmutable;

/**
 * What a remote was asked at one host over a period, summed up.
 */
final readonly class TrafficSummary
{
    /**
     * @param string|null $remoteKey null for the requests no remote claims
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
