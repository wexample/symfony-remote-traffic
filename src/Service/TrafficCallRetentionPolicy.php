<?php

namespace Wexample\SymfonyRemoteTraffic\Service;

use DateInterval;
use DateTimeImmutable;
use Wexample\SymfonyRemoteTraffic\Repository\TrafficCallRepository;
use Wexample\SymfonyRetention\Interface\RetentionPolicyInterface;

/**
 * The calls expire: every request is kept, so the table grows by as much as
 * the application asks, and this is what bounds it. A month by default; the
 * application says otherwise under `wexample_symfony_retention.policies`.
 */
class TrafficCallRetentionPolicy implements RetentionPolicyInterface
{
    public const string KEY = 'remote_traffic_calls';

    public const string RETENTION = 'P30D';

    public function __construct(
        private readonly TrafficCallRepository $calls,
    ) {
    }

    public function getKey(): string
    {
        return self::KEY;
    }

    public function getLabel(): string
    {
        return 'Requests to the remotes';
    }

    public function getRetention(): DateInterval
    {
        return new DateInterval(self::RETENTION);
    }

    public function apply(DateTimeImmutable $before): int
    {
        return $this->calls->deleteBefore($before);
    }
}
