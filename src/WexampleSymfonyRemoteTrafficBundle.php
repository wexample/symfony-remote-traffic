<?php

namespace Wexample\SymfonyRemoteTraffic;

use LogicException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Wexample\SymfonyHelpers\Class\AbstractBundle;
use Wexample\SymfonyRemote\WexampleSymfonyRemoteBundle;
use Wexample\SymfonySecurity\Helper\SecurityBundleHelper;

/**
 * The requests an application makes to its remotes, kept one row each: where
 * it went, how it ended, how long it took, what an error answered. The remotes
 * report them (symfony-remote's `report_calls`, turned on here); this bundle
 * keeps them, reads them back and lets them expire.
 */
class WexampleSymfonyRemoteTrafficBundle extends AbstractBundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        // Its maskers are what keeps the app's secrets out of the rows.
        SecurityBundleHelper::assertRegistered($container, static::class);

        if (! $container->hasExtension('wexample_symfony_remote')) {
            throw new LogicException(sprintf(
                '%s requires %s, which reports the requests it keeps: add it to config/bundles.php.',
                static::class,
                WexampleSymfonyRemoteBundle::class
            ));
        }
    }
}
