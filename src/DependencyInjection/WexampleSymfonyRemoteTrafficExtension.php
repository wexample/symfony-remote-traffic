<?php

namespace Wexample\SymfonyRemoteTraffic\DependencyInjection;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Wexample\SymfonyHelpers\DependencyInjection\AbstractWexampleSymfonyExtension;

class WexampleSymfonyRemoteTrafficExtension extends AbstractWexampleSymfonyExtension
{
    public const string PARAMETER_ENABLED = 'wexample_symfony_remote_traffic.enabled';

    public const string PARAMETER_RETENTION_DAYS = 'wexample_symfony_remote_traffic.retention_days';

    public const string PARAMETER_EXCLUDED_HOSTS = 'wexample_symfony_remote_traffic.excluded_hosts';

    /**
     * Asks the remotes to tell their requests, so that installing the bundle
     * is all an application does. What the app says of `report_calls` itself
     * still wins: a prepended value is the first one overridden.
     */
    public function prepend(ContainerBuilder $container): void
    {
        parent::prepend($container);

        $container->prependExtensionConfig('wexample_symfony_remote', ['report_calls' => true]);
    }

    public function load(
        array $configs,
        ContainerBuilder $container
    ): void {
        $config = $this->processConfiguration(new Configuration(), $configs);

        // Parameters, read where they are used: each may come from the environment.
        $container->setParameter(self::PARAMETER_ENABLED, $config['enabled']);
        $container->setParameter(self::PARAMETER_RETENTION_DAYS, $config['retention_days']);
        $container->setParameter(self::PARAMETER_EXCLUDED_HOSTS, $config['excluded_hosts']);

        $this->loadConfig(
            __DIR__,
            $container
        );
    }
}
