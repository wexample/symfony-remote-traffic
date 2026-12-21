<?php

namespace Wexample\SymfonyRemoteTraffic\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Wexample\PhpApi\Exceptions\ApiException;
use Wexample\PhpRemote\Class\RemoteCall;
use Wexample\SymfonyRemoteTraffic\Entity\TrafficCall;
use Wexample\SymfonyRemoteTraffic\Repository\TrafficCallRepository;
use Wexample\SymfonyRemoteTraffic\Service\TrafficRecorder;
use Wexample\SymfonyRemoteTraffic\Tests\Fixtures\Http\ScriptedResponseFactory;

/**
 * The fixture app asks as an application does — its HttpClient directly, and
 * a configured client through it; what is kept is read back from the table.
 */
class TrafficRecordingTest extends KernelTestCase
{
    private HttpClientInterface $httpClient;

    private TrafficCallRepository $calls;

    private TrafficRecorder $recorder;

    protected function setUp(): void
    {
        self::bootKernel();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        (new SchemaTool($entityManager))->createSchema($entityManager->getMetadataFactory()->getAllMetadata());

        $this->httpClient = self::getContainer()->get('http_client');
        $this->calls = self::getContainer()->get('test.traffic_calls');
        $this->recorder = self::getContainer()->get('test.traffic_recorder');
    }

    public function testARequestIsKeptOnceTheResponseThatMadeItIsSent(): void
    {
        $this->assertSame('ok', $this->httpClient->request('GET', 'https://feed.test:8443/items?page=2')->getContent());

        $this->assertSame([], $this->calls->findRecent(10));

        self::getContainer()->get('event_dispatcher')->dispatch(
            new TerminateEvent(self::$kernel, new Request(), new Response()),
            KernelEvents::TERMINATE
        );

        $call = $this->calls->findRecent(10)[0];
        $this->assertCount(1, $this->calls->findRecent(10));
        $this->assertNull($call->getRemoteKey());
        $this->assertSame('GET', $call->getMethod());
        $this->assertSame('feed.test:8443', $call->getHost());
        $this->assertSame('https://feed.test:8443/items?page=2', $call->getUrl());
        $this->assertSame(200, $call->getStatusCode());
        $this->assertFalse($call->isFailed());
        $this->assertSame(2, $call->getReceivedBytes());
        $this->assertNull($call->getError());
        $this->assertNull($call->getExcerpt());
        $this->assertEqualsWithDelta(time(), $call->getStartedAt()->getTimestamp(), 5);
    }

    public function testAConfiguredClientIsKeptUnderItsKeyWithWhatAnErrorAnswered(): void
    {
        self::getContainer()->get(ScriptedResponseFactory::class)->responses[] = new MockResponse(
            '{"message": "The key s3cr3t-k3y is revoked."}',
            ['http_code' => 403]
        );

        try {
            self::getContainer()->get('wexample_symfony_remote.client.demo')->get('things');
            $this->fail('An error status is raised.');
        } catch (ApiException) {
        }

        $this->recorder->flush();

        $call = $this->calls->findRecent(10, 'demo')[0];
        $this->assertSame('demo.test', $call->getHost());
        $this->assertSame(403, $call->getStatusCode());
        $this->assertTrue($call->isFailed());
        $this->assertSame('{"message": "The key [redacted] is revoked."}', $call->getExcerpt());
        $this->assertSame([], $this->calls->findRecent(10, ''));
    }

    public function testNoCredentialIsKeptNeitherTheOnesARemoteKnowsNorTheApps(): void
    {
        self::getContainer()->get(ScriptedResponseFactory::class)->responses[] = new MockResponse(
            'Denied: https://feed.test/items?session=abc123',
            ['http_code' => 401]
        );

        $response = $this->httpClient->request('GET', 'https://bob:hunter2@feed.test/items?api_key=k3y&session=abc123&page=2');
        $this->assertSame(401, $response->getStatusCode());
        $response->getContent(false);
        $this->recorder->flush();

        $call = $this->calls->findRecent(1)[0];
        $this->assertSame('https://feed.test/items?api_key=[redacted]&session=[redacted]&page=2', $call->getUrl());
        $this->assertSame('Denied: https://feed.test/items?session=[redacted]', $call->getExcerpt());
    }

    public function testTheCallsAreWrittenBeforeTooManyWait(): void
    {
        for ($index = 1; $index < TrafficRecorder::BUFFER_SIZE; ++$index) {
            $this->recorder->record(new RemoteCall('import', 'GET', 'https://feed.test/page/'.$index, 200));
        }

        $this->assertSame([], $this->calls->findRecent(1));

        $this->recorder->record(new RemoteCall('import', 'GET', 'https://feed.test/page/last', 200));

        $this->assertCount(TrafficRecorder::BUFFER_SIZE, $this->calls->findRecent(1000));
    }

    public function testAHostTheAppLeavesOutIsNotKept(): void
    {
        foreach (['http://hub.test:3000/.well-known/mercure', 'https://cache.internal.test/purge', 'http://[::1]:3000/render', 'https://hub.test/elsewhere', 'https://feed.test/items'] as $url) {
            $this->httpClient->request('POST', $url)->getContent();
        }

        $this->recorder->flush();

        $this->assertSame(
            ['feed.test', 'hub.test'],
            array_map(static fn (TrafficCall $call): string => $call->getHost(), $this->calls->findRecent(10))
        );
    }

    public function testWhatIsNoRequestIsKeptWithoutAStatusAndFailsOnlyWhenStopped(): void
    {
        // Two sessions with a mail server, as php-remote's RemoteReporter::observe() tells them.
        $this->recorder->record(new RemoteCall('imap', 'IMAP', 'imaps://mail.example.org:993', null, 840.0, sentBytes: 120, receivedBytes: 4096));
        $this->recorder->record(new RemoteCall('imap', 'IMAP', 'imaps://mail.example.org:993', null, 15.0, 'Connection refused.'));
        $this->recorder->flush();

        [$refused, $done] = $this->calls->findRecent(10, 'imap');

        $this->assertNull($done->getStatusCode());
        $this->assertFalse($done->isFailed());
        $this->assertSame(['IMAP', 'mail.example.org:993', 840, 4096], [$done->getMethod(), $done->getHost(), $done->getDurationMs(), $done->getReceivedBytes()]);
        $this->assertNull($refused->getStatusCode());
        $this->assertTrue($refused->isFailed());
        $this->assertSame('Connection refused.', $refused->getError());

        $summary = $this->calls->summarize(new DateTimeImmutable('-1 hour'), null, 'imap')[0];
        $this->assertSame([2, 1], [$summary->calls, $summary->failures]);
    }

    public function testACallToldOnceTheWorkIsOverIsWrittenAtOnce(): void
    {
        $this->recorder->record(new RemoteCall('import', 'GET', 'https://feed.test/page/1', 200));
        $this->recorder->flush();

        // An answer let go late, with the exception that carried it.
        $this->recorder->record(new RemoteCall('import', 'GET', 'https://feed.test/page/2', 500));

        $this->assertCount(2, $this->calls->findRecent(10));

        // The next request a worker serves waits for its own end again.
        self::getContainer()->get('services_resetter')->reset();
        $this->recorder->record(new RemoteCall('import', 'GET', 'https://feed.test/page/3', 200));

        $this->assertCount(2, $this->calls->findRecent(10));

        $this->recorder->flush();

        $this->assertCount(3, $this->calls->findRecent(10));
    }

    public function testTheCallsOfASameSecondReadInTheOrderTheyWereMadeWheneverTold(): void
    {
        $second = new DateTimeImmutable('2026-12-19 14:00:00.000000');

        // Told last first, as an attempt that failed is told after the one that worked.
        foreach ([[900, 'third'], [100, 'first'], [500, 'second']] as [$milliseconds, $path]) {
            $this->recorder->record(new RemoteCall('import', 'GET', 'https://feed.test/'.$path, 200, startedAt: $second->modify('+'.$milliseconds.' milliseconds')));
        }

        $this->recorder->flush();

        $this->assertSame(
            ['https://feed.test/third', 'https://feed.test/second', 'https://feed.test/first'],
            array_map(static fn (TrafficCall $call): string => $call->getUrl(), $this->calls->findRecent(10))
        );
    }

    public function testNothingIsWrittenInsideATransactionOfTheAppsOwnUntilItEnds(): void
    {
        $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $connection->beginTransaction();

        for ($index = 0; $index <= TrafficRecorder::BUFFER_SIZE; ++$index) {
            $this->recorder->record(new RemoteCall('import', 'GET', 'https://feed.test/page/'.$index, 200));
        }

        // More wait than are written at once elsewhere, and none is: a row would share the fate of the work.
        $this->assertSame([], $this->calls->findRecent(1));

        $connection->rollBack();
        $this->recorder->record(new RemoteCall('import', 'GET', 'https://feed.test/page/last', 200));

        // Its work undone, what the app asked is kept all the same.
        $this->assertCount(TrafficRecorder::BUFFER_SIZE + 2, $this->calls->findRecent(1000));
    }

    public function testTooManyWaitingAreWrittenEvenInsideATransaction(): void
    {
        $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $connection->beginTransaction();

        for ($index = 0; $index < TrafficRecorder::BUFFER_LIMIT; ++$index) {
            $this->recorder->record(new RemoteCall('import', 'GET', 'https://feed.test/page/'.$index, 200));
        }

        $this->assertCount(TrafficRecorder::BUFFER_LIMIT, $this->calls->findRecent(TrafficRecorder::BUFFER_LIMIT + 1));

        $connection->rollBack();
    }

    public function testACallIsDatedInUtcWhateverTheZoneOfTheServer(): void
    {
        $zone = date_default_timezone_get();
        date_default_timezone_set('Asia/Tokyo');

        try {
            $at = new DateTimeImmutable('2026-12-19 23:30:00', new DateTimeZone('Europe/Paris'));
            $this->recorder->record(new RemoteCall('import', 'GET', 'https://feed.test/items', 200, startedAt: $at));
            $this->recorder->flush();
            self::getContainer()->get(EntityManagerInterface::class)->clear();

            $kept = $this->calls->findRecent(1)[0]->getStartedAt();
        } finally {
            date_default_timezone_set($zone);
        }

        $this->assertSame($at->getTimestamp(), $kept->getTimestamp());
        $this->assertSame('2026-12-19 22:30:00 UTC', $kept->format('Y-m-d H:i:s T'));
    }

    public function testWhatARequestLeftWaitingIsWrittenBeforeAWorkerServesTheNext(): void
    {
        $this->recorder->record(new RemoteCall('import', 'GET', 'https://feed.test/page/1', 200));

        self::getContainer()->get('services_resetter')->reset();

        $this->assertCount(1, $this->calls->findRecent(10));
    }

    public function testACallThatCannotBeKeptFailsNothing(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->getConnection()->executeStatement('DROP TABLE '.$entityManager->getClassMetadata(TrafficCall::class)->getTableName());

        $this->assertSame('ok', $this->httpClient->request('GET', 'https://feed.test/items')->getContent());
        $this->recorder->flush();

        // Let go rather than kept for a table that may never come.
        $this->recorder->flush();
        $this->addToAssertionCount(1);
    }
}
