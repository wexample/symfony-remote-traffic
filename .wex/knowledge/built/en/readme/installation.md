## Installation

```php
// config/bundles.php — beside symfony-remote and symfony-security, both required
Wexample\SymfonyRemoteTraffic\WexampleSymfonyRemoteTrafficBundle::class => ['all' => true],
```

One table, `remote_traffic_call`: generate its migration as for any entity (`doctrine:migrations:diff`). Until it exists, nothing is kept and each attempt is logged as an error — the requests themselves are not affected.

```yaml
# config/packages/wexample_symfony_remote_traffic.yaml — every value optional
wexample_symfony_remote_traffic:
  enabled: true          # false: nothing is kept; read at each request, so '%env(bool:REMOTE_TRAFFIC)%' does
  retention_days: 30     # a request is deleted after this many days; 0 keeps them all
  excluded_hosts: []     # hosts whose requests are not kept: ['mercure', '*.internal.example']
```

Everything sent through the app's HttpClient is kept, what the app asks of its own services included — the hub it publishes its live updates to, at each of them. `excluded_hosts` leaves a host out, written as the `host` column reads it (with its port when the address names one), `*` standing for anything.

The retention is applied once a day by `remote-traffic:purge`, declared on the Scheduler: it runs wherever the app's scheduler worker does, or from a cron.
