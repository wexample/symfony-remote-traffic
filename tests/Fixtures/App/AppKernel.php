<?php

namespace Wexample\SymfonyRemoteTraffic\Tests\Fixtures\App;

use Wexample\SymfonyRemote\WexampleSymfonyRemoteBundle;
use Wexample\SymfonyRemoteTraffic\WexampleSymfonyRemoteTrafficBundle;
use Wexample\SymfonyRetention\WexampleSymfonyRetentionBundle;
use Wexample\SymfonySecurity\WexampleSymfonySecurityBundle;
use Wexample\SymfonyTesting\Tests\Fixtures\AbstractFixtureKernel;

class AppKernel extends AbstractFixtureKernel
{
    protected function getFixtureDir(): string
    {
        return __DIR__;
    }

    protected function getExtraBundles(): iterable
    {
        return [
            new WexampleSymfonySecurityBundle(),
            new WexampleSymfonyRemoteBundle(),
            new WexampleSymfonyRetentionBundle(),
            new WexampleSymfonyRemoteTrafficBundle(),
        ];
    }

    protected function getConfigFiles(): array
    {
        return [__DIR__.'/config/config.yaml'];
    }
}
