<?php

namespace Wexample\SymfonyRemoteTraffic\Tests\Fixtures\App;

/**
 * The fixture app with the bundle installed and turned off.
 */
class DisabledAppKernel extends AppKernel
{
    protected function getConfigFiles(): array
    {
        return [
            ...parent::getConfigFiles(),
            __DIR__.'/config/disabled.yaml',
        ];
    }
}
