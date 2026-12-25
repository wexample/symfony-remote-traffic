# symfony-remote-traffic

Version: 2.0.2

The requests an application makes to its remotes, kept one row each: where they went, how they ended, how long they took, what an error answered

## Table of Contents

- [Installation](#installation)
- [Introduction](#introduction)

## Installation

```php
// config/bundles.php — beside symfony-remote, symfony-security and symfony-retention, all three required
Wexample\SymfonyRemoteTraffic\WexampleSymfonyRemoteTrafficBundle::class => ['all' => true],
```

One table, `remote_traffic_call`: generate its migration as for any entity (`doctrine:migrations:diff`). Until it exists, nothing is kept and each attempt is logged as an error — the requests themselves are not affected.

```yaml
# config/packages/wexample_symfony_remote_traffic.yaml — every value optional
wexample_symfony_remote_traffic:
  enabled: true          # false: nothing is kept; read at each request, so '%env(bool:REMOTE_TRAFFIC)%' does
  excluded_hosts: []     # hosts whose requests are not kept: ['mercure', '*.internal.example']
```

Everything sent through the app's HttpClient is kept, what the app asks of its own services included — the hub it publishes its live updates to, at each of them. `excluded_hosts` leaves a host out, written as the `host` column reads it (with its port when the address names one), `*` standing for anything.

A request is kept thirty days. `symfony-retention` lets it expire, once a day with every other retention of the application, and takes what the application says otherwise:

```yaml
wexample_symfony_retention:
  policies:
    remote_traffic_calls: P90D     # or `forever`
```

`symfony-remote-traffic` keeps the requests an application makes to its remotes, one row each: which remote, where it went, how it ended, how long it took, how much came back, and — when it failed — what the transport said or the beginning of what the remote answered.

The remotes tell their requests themselves (`symfony-remote`'s `report_calls`, which installing this bundle turns on): the php-api clients declared in configuration, the remotes asked over Symfony's HttpClient, and any other request sent through `http_client`, kept without a remote's name. This bundle writes them, reads them back — the latest, a sum per remote and host, a count per hour — and deletes them past a retention.

No credential is kept. A request comes already redacted by `php-remote` — the user and password of its address, the query parameters named like a credential, the secrets its remote declares —, then goes through the maskers the application declares for its logs (`symfony-security`).

What leaves through php-api or Symfony's HttpClient is seen without anything being written for it; what leaves otherwise is seen where its package tells it — each request of Stripe's SDK (`symfony-remote-payment-stripe`), each session with a mail server (`symfony-remote-imap`), a row with no status. What opens a connection of its own outside these — an SMTP relay, the database, a cache — is not. A request that stalls and is given up on is kept as the failure it is, with what the wait said.
