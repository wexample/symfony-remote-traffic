<?php

namespace Wexample\SymfonyRemoteTraffic\Tests\Integration;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Wexample\SymfonyRemote\Class\ReportingHttpClient;
use Wexample\SymfonyRemoteTraffic\Tests\Fixtures\App\DisabledAppKernel;

/**
 * Installed and turned off: nothing is asked of the remotes, nothing is kept.
 */
class TrafficDisabledTest extends KernelTestCase
{
    protected static function getKernelClass(): string
    {
        return DisabledAppKernel::class;
    }

    public function testNothingIsReportedNorKept(): void
    {
        self::bootKernel();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        (new SchemaTool($entityManager))->createSchema($entityManager->getMetadataFactory()->getAllMetadata());

        $this->assertNotInstanceOf(ReportingHttpClient::class, self::getContainer()->get('http_client.transport'));
        $this->assertSame('ok', self::getContainer()->get('http_client')->request('GET', 'https://feed.test/items')->getContent());

        self::getContainer()->get('test.traffic_recorder')->flush();

        $this->assertSame([], self::getContainer()->get('test.traffic_calls')->findRecent(10));
    }
}
