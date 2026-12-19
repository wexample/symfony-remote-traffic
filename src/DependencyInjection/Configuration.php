<?php

namespace Wexample\SymfonyRemoteTraffic\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('wexample_symfony_remote_traffic');

        $treeBuilder->getRootNode()
            ->children()
                ->booleanNode('enabled')
                    ->defaultTrue()
                    ->info('False keeps nothing. Read at each request, so an environment variable may say it. The remotes go on telling their requests: `wexample_symfony_remote.report_calls: false` leaves the transport itself untouched.')
                ->end()
                ->arrayNode('excluded_hosts')
                    ->info('Hosts whose requests are not kept, each as the `host` column reads it — with its port when the address names one —, `*` standing for anything: the hub an app publishes its live updates to, asked at each of them.')
                    ->scalarPrototype()->end()
                    ->defaultValue([])
                ->end()
                ->integerNode('retention_days')
                    ->info('A request is deleted after this many days; 0 keeps them all.')
                    ->defaultValue(30)
                    ->min(0)
                ->end()
            ->end();

        return $treeBuilder;
    }
}
