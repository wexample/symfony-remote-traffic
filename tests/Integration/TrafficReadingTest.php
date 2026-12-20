<?php

namespace Wexample\SymfonyRemoteTraffic\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Wexample\PhpRemote\Class\RemoteCall;
use Wexample\SymfonyRemoteTraffic\Class\TrafficSummary;
use Wexample\SymfonyRemoteTraffic\Entity\TrafficCall;
use Wexample\SymfonyRemoteTraffic\Repository\TrafficCallRepository;
use Wexample\SymfonyRemoteTraffic\Service\TrafficCallRetentionPolicy;
use Wexample\SymfonyRemoteTraffic\Service\TrafficRecorder;
use Wexample\SymfonyRetention\Service\RetentionRunner;

/**
 * A known traffic, written as the remotes would report it, read back every way.
 */
class TrafficReadingTest extends KernelTestCase
{
    private TrafficCallRepository $calls;

    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        self::bootKernel();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        (new SchemaTool($entityManager))->createSchema($entityManager->getMetadataFactory()->getAllMetadata());

        $this->calls = self::getContainer()->get('test.traffic_calls');
        $this->now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        /** @var TrafficRecorder $recorder */
        $recorder = self::getContainer()->get('test.traffic_recorder');

        foreach ([
            // remote, address, status, ms, received, when, error, excerpt
            ['kraken', 'https://api.kraken.test/0/public/Ticker?pair=XBTEUR', 200, 120.4, 900, '-3 hours', null, null],
            ['kraken', 'https://api.kraken.test/0/public/Ticker?pair=ETHEUR', 200, 80.0, 700, '-2 hours', null, null],
            ['kraken', 'https://api.kraken.test/0/private/Balance', 503, 400.0, 30, '-2 hours', null, 'Service unavailable'],
            ['kraken', 'https://futures.kraken.test/derivatives/api/v3/tickers', 200, 60.0, 5000, '-1 hour', null, null],
            ['ecb', 'https://data.ecb.test/rates.xml', 0, 10000.0, 0, '-1 hour', 'Idle timeout reached.', null],
            [null, 'http://localhost:3000/render', 200, 15.0, 100, '-30 minutes', null, null],
            ['kraken', 'https://api.kraken.test/0/public/Time', 200, 50.0, 10, '-40 days', null, null],
        ] as [$remote, $url, $status, $duration, $received, $when, $error, $excerpt]) {
            $recorder->record(new RemoteCall($remote, 'GET', $url, $status, $duration, $error, $excerpt, 0, $received, $this->now->modify($when)));
        }

        $recorder->flush();
    }

    public function testTheLatestCallsComeFirstOfEveryRemoteOrOfOneAllOrFailed(): void
    {
        $urls = static fn (array $calls): array => array_map(static fn (TrafficCall $call): string => (string) parse_url($call->getUrl(), PHP_URL_PATH), $calls);

        $this->assertSame(['/render', '/rates.xml', '/derivatives/api/v3/tickers'], $urls($this->calls->findRecent(3)));
        $this->assertSame(['/rates.xml'], $urls($this->calls->findRecent(10, 'ecb')));
        $this->assertSame(['/render'], $urls($this->calls->findRecent(10, '')));
        $this->assertSame(['/rates.xml', '/0/private/Balance'], $urls($this->calls->findRecent(10, failedOnly: true)));
        $this->assertSame(['/0/private/Balance'], $urls($this->calls->findRecent(10, 'kraken', true)));

        // Between two dates, said in any zone: from the first, before the second.
        $paris = new DateTimeZone('Europe/Paris');
        $this->assertSame(
            ['/0/private/Balance', '/0/public/Ticker'],
            $urls($this->calls->findRecent(10, 'kraken', from: $this->now->modify('-2 hours -1 minute')->setTimezone($paris), to: $this->now->modify('-1 hour')->setTimezone($paris)))
        );
        $this->assertSame(['/0/public/Time'], $urls($this->calls->findRecent(10, to: $this->now->modify('-1 day'))));
        $this->assertSame([], $urls($this->calls->findRecent(10, 'kraken', true, $this->now->modify('-1 hour'))));
    }

    public function testThePeriodIsSummedUpPerRemoteAndHostTheMostAskedFirst(): void
    {
        $summaries = $this->calls->summarize($this->now->modify('-24 hours'));

        $this->assertSame(
            [
                ['kraken', 'api.kraken.test', 3, 1, 200, 400, 1630],
                ['ecb', 'data.ecb.test', 1, 1, 10000, 10000, 0],
                ['kraken', 'futures.kraken.test', 1, 0, 60, 60, 5000],
                [null, 'localhost:3000', 1, 0, 15, 15, 100],
            ],
            array_map(static fn (TrafficSummary $summary): array => [
                $summary->remoteKey,
                $summary->host,
                $summary->calls,
                $summary->failures,
                $summary->averageDurationMs,
                $summary->maxDurationMs,
                $summary->receivedBytes,
            ], $summaries)
        );
        $this->assertEqualsWithDelta(1 / 3, $summaries[0]->getFailureRate(), 0.001);
        $this->assertSame($this->now->modify('-2 hours')->format('Y-m-d H:i:s'), $summaries[0]->lastCallAt->format('Y-m-d H:i:s'));
    }

    public function testThePeriodIsSummedUpForOneRemoteOrPerRemoteEveryHostTogether(): void
    {
        $from = $this->now->modify('-24 hours');
        $row = static fn (TrafficSummary $summary): array => [$summary->remoteKey, $summary->host, $summary->hosts, $summary->calls, $summary->failures, $summary->averageDurationMs];

        $this->assertSame(
            [['kraken', 'api.kraken.test', 1, 3, 1, 200], ['kraken', 'futures.kraken.test', 1, 1, 0, 60]],
            array_map($row, $this->calls->summarize($from, remoteKey: 'kraken'))
        );
        $this->assertSame([[null, 'localhost:3000', 1, 1, 0, 15]], array_map($row, $this->calls->summarize($from, remoteKey: '')));
        $this->assertSame(
            [['kraken', 'api.kraken.test', 2, 4, 1, 165], ['ecb', 'data.ecb.test', 1, 1, 1, 10000], [null, 'localhost:3000', 1, 1, 0, 15]],
            array_map($row, $this->calls->summarizePerRemote($from))
        );
    }

    public function testTheCallsOfEachRemoteAreCountedPerHour(): void
    {
        $hour = fn (string $when): string => $this->now->modify($when)->format('Y-m-d H');

        $this->assertEquals(
            [
                'kraken' => [$hour('-3 hours') => 1, $hour('-2 hours') => 2, $hour('-1 hour') => 1],
                'ecb' => [$hour('-1 hour') => 1],
                '' => [$hour('-30 minutes') => 1],
            ],
            $this->calls->countPerHourPerRemote($this->now->modify('-24 hours'), $this->now->modify('+1 minute'))
        );
    }

    public function testTheCallsAreCountedPerHour(): void
    {
        $hour = fn (string $when): string => $this->now->modify($when)->format('Y-m-d H');

        $this->assertSame(
            [
                $hour('-3 hours') => ['calls' => 1, 'failures' => 0],
                $hour('-2 hours') => ['calls' => 2, 'failures' => 1],
                $hour('-1 hour') => ['calls' => 1, 'failures' => 0],
            ],
            $this->calls->countPerHour($this->now->modify('-24 hours'), $this->now->modify('+1 minute'), 'kraken')
        );
        $this->assertSame(6, array_sum(array_column($this->calls->countPerHour($this->now->modify('-24 hours'), $this->now->modify('+1 minute')), 'calls')));
        $this->assertSame(1, array_sum(array_column($this->calls->countPerHour($this->now->modify('-24 hours'), $this->now->modify('+1 minute'), ''), 'calls')));
    }

    public function testACallExpiresAMonthAfterItWasMadeByThePassOfEveryRetention(): void
    {
        /** @var RetentionRunner $runner */
        $runner = self::getContainer()->get('test.retention_runner');

        $result = $runner->apply(TrafficCallRetentionPolicy::KEY);

        $this->assertSame(1, $result->expired);
        $this->assertSame(30, $result->retention->d);
        $this->assertCount(6, $this->calls->findRecent(100));
        $this->assertSame(0, $runner->apply(TrafficCallRetentionPolicy::KEY)->expired);
    }

    public function testTheTrafficReadsFromATerminal(): void
    {
        $tester = new CommandTester((new Application(self::$kernel))->find('remote-traffic:show'));

        $tester->execute(['--hours' => 24, '--last' => 2, '--failed' => true]);
        $display = $tester->getDisplay();

        $tester->assertCommandIsSuccessful();
        $this->assertMatchesRegularExpression('/kraken\s+api\.kraken\.test\s+3\s+1 \(33 %\)\s+200\s+400/', $display);
        $this->assertMatchesRegularExpression('/—\s+localhost:3000\s+1\s+0\s/', $display);
        $this->assertStringContainsString('Idle timeout reached.', $display);
        $this->assertStringContainsString('Service unavailable', $display);
        $this->assertStringNotContainsString('/render', $display);
    }

    public function testTheRetentionIsAmongThoseTheApplicationLists(): void
    {
        $tester = new CommandTester((new Application(self::$kernel))->find('retention:list'));

        $tester->execute([]);

        $this->assertMatchesRegularExpression('/remote_traffic_calls\s+Requests to the remotes\s+30 days\s+its package/', $tester->getDisplay());
    }
}
