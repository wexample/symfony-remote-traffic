<?php

namespace Wexample\SymfonyRemoteTraffic\Entity;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Wexample\Pseudocode\Attribute\PseudocodeExport;
use Wexample\SymfonyHelpers\Entity\AbstractEntity;
use Wexample\SymfonyRemoteTraffic\Repository\TrafficCallRepository;

/**
 * One request the application made, as its transport reported it (php-remote's
 * RemoteCall). Written by TrafficRecorder, through the connection; read back
 * by TrafficCallRepository; deleted past the retention.
 *
 * No credential is kept: the address and the texts come redacted by RemoteCall,
 * then go through the app's maskers.
 *
 * Exported with its table and columns (assets/data/entity/traffic_call.json):
 * a Python process writes its own calls in the same table, through the entity
 * wexample-remote-orm generates from it.
 */
#[ORM\Entity(repositoryClass: TrafficCallRepository::class)]
#[PseudocodeExport(inherited: true)]
#[ORM\Table(name: 'remote_traffic_call')]
#[ORM\Index(name: 'remote_traffic_call_started', columns: ['started_at'])]
#[ORM\Index(name: 'remote_traffic_call_remote', columns: ['remote_key', 'started_at'])]
#[ORM\Index(name: 'remote_traffic_call_host', columns: ['host', 'started_at'])]
class TrafficCall extends AbstractEntity
{
    /**
     * The remote asked; null for a request no remote claims — sent by the app
     * through its HttpClient directly.
     */
    #[ORM\Column(name: 'remote_key', type: Types::STRING, length: 128, nullable: true)]
    private ?string $remoteKey = null;

    #[ORM\Column(type: Types::STRING, length: 16)]
    private string $method;

    /**
     * Where it went, with the port when the address names one.
     */
    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $host;

    #[ORM\Column(type: Types::TEXT)]
    private string $url;

    /**
     * 0 when nothing came; none for what has no status to answer — a session
     * with a mail server, a command —, which `failed` alone tells the end of.
     */
    #[ORM\Column(name: 'status_code', type: Types::SMALLINT, nullable: true)]
    private ?int $statusCode;

    /**
     * Nothing usable came: no answer, one cut on the way, or an error status
     * (RemoteCall::isFailure()). Kept, so that what counts as a failure is
     * said once, where the call is made.
     */
    #[ORM\Column(type: Types::BOOLEAN)]
    private bool $failed;

    #[ORM\Column(name: 'duration_ms', type: Types::INTEGER)]
    private int $durationMs;

    #[ORM\Column(name: 'sent_bytes', type: Types::BIGINT)]
    private int $sentBytes;

    #[ORM\Column(name: 'received_bytes', type: Types::BIGINT)]
    private int $receivedBytes;

    /**
     * UTC.
     */
    #[ORM\Column(name: 'started_at', type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $startedAt;

    /**
     * Why nothing usable came, as the transport says it.
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $error = null;

    /**
     * The beginning of what an error status answered.
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $excerpt = null;

    public function getRemoteKey(): ?string
    {
        return $this->remoteKey;
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function getHost(): string
    {
        return $this->host;
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    public function getStatusCode(): ?int
    {
        return $this->statusCode;
    }

    public function isFailed(): bool
    {
        return $this->failed;
    }

    public function getDurationMs(): int
    {
        return $this->durationMs;
    }

    public function getSentBytes(): int
    {
        return $this->sentBytes;
    }

    public function getReceivedBytes(): int
    {
        return $this->receivedBytes;
    }

    public function getStartedAt(): DateTimeImmutable
    {
        // Written in UTC, read back by Doctrine in the server's own zone: the same wall time, said in UTC again.
        return new DateTimeImmutable($this->startedAt->format('Y-m-d H:i:s'), new DateTimeZone('UTC'));
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    public function getExcerpt(): ?string
    {
        return $this->excerpt;
    }
}
