<?php

namespace Wexample\SymfonyRemoteTraffic;

use LogicException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Wexample\SymfonyHelpers\Class\AbstractBundle;
use Wexample\SymfonyPseudocode\Interface\PseudocodeBundleInterface;
use Wexample\SymfonyRemote\WexampleSymfonyRemoteBundle;
use Wexample\SymfonyRetention\WexampleSymfonyRetentionBundle;
use Wexample\SymfonySecurity\Helper\SecurityBundleHelper;

/**
 * The requests an application makes to its remotes, kept one row each: where
 * it went, how it ended, how long it took, what an error answered. The remotes
 * report them (symfony-remote's `report_calls`, turned on here); this bundle
 * keeps them and reads them back; symfony-retention lets them expire, by the
 * policy declared here.
 *
 * Its entity is exported (PseudocodeBundleInterface), its table and columns
 * with it: what wexample-remote-orm generates the Python entity from, which
 * writes the same table.
 */
class WexampleSymfonyRemoteTrafficBundle extends AbstractBundle implements PseudocodeBundleInterface
{
    public static function getPseudocodeSourcePaths(): array
    {
        return [__DIR__.'/'];
    }

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        // Its maskers are what keeps the app's secrets out of the rows.
        SecurityBundleHelper::assertRegistered($container, static::class);

        foreach ([
            'wexample_symfony_remote' => [WexampleSymfonyRemoteBundle::class, 'reports the requests it keeps'],
            // Every request is kept: without the pass that lets them expire, the table only grows.
            'wexample_symfony_retention' => [WexampleSymfonyRetentionBundle::class, 'lets them expire'],
        ] as $extension => [$bundle, $role]) {
            if (! $container->hasExtension($extension)) {
                throw new LogicException(sprintf('%s requires %s, which %s: add it to config/bundles.php.', static::class, $bundle, $role));
            }
        }
    }
}
