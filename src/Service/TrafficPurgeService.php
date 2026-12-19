<?php

namespace Wexample\SymfonyRemoteTraffic\Service;

use DateTimeImmutable;
use DateTimeZone;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Wexample\SymfonyRemoteTraffic\DependencyInjection\WexampleSymfonyRemoteTrafficExtension;
use Wexample\SymfonyRemoteTraffic\Repository\TrafficCallRepository;

/**
 * Deletes the calls made longer ago than the retention: every request is
 * kept, so the table grows by as much as the app asks until this runs.
 */
class TrafficPurgeService
{
    public function __construct(
        private readonly TrafficCallRepository $calls,
        #[Autowire('%'.WexampleSymfonyRemoteTrafficExtension::PARAMETER_RETENTION_DAYS.'%')]
        private readonly ?int $retentionDays,
    ) {
    }

    /**
     * @return int|null the calls deleted; null when nothing expires
     */
    public function purge(): ?int
    {
        if (null === $this->retentionDays) {
            return null;
        }

        return $this->calls->deleteBefore(new DateTimeImmutable(sprintf('-%d days', $this->retentionDays), new DateTimeZone('UTC')));
    }
}
