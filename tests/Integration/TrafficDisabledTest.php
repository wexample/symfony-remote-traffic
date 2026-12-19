<?php

namespace Wexample\SymfonyRemoteTraffic\Tests\Integration;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Wexample\PhpRemote\Class\RemoteCall;
use Wexample\SymfonyRemoteTraffic\Tests\Fixtures\App\DisabledAppKernel;

/**
 * Installed and turned off by the environment: the remotes go on telling
 * their requests, and nothing is kept.
 */
class TrafficDisabledTest extends KernelTestCase
{
    protected static function getKernelClass(): string
    {
        return DisabledAppKernel::class;
    }

    public function testNothingIsKept(): void
    {
        self::bootKernel();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        (new SchemaTool($entityManager))->createSchema($entityManager->getMetadataFactory()->getAllMetadata());

        $told = 0;
        self::getContainer()->get('event_dispatcher')->addListener(RemoteCall::class, static function () use (&$told): void {
            ++$told;
        });

        $this->assertSame('ok', self::getContainer()->get('http_client')->request('GET', 'https://feed.test/items')->getContent());

        self::getContainer()->get('test.traffic_recorder')->flush();

        $this->assertSame(1, $told);
        $this->assertSame([], self::getContainer()->get('test.traffic_calls')->findRecent(10));
    }
}
