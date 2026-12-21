## What is kept

Each request is a `TrafficCall`:

| Field | What it holds |
|---|---|
| `remoteKey` | The remote asked; null for a request no remote claims |
| `method`, `url`, `host` | What was asked, credentials redacted; the host with its port when the address names one |
| `statusCode` | What came back; 0 when nothing did; none for what has no status to answer — a session with a mail server, a command |
| `failed` | Nothing usable came: no answer, one cut on the way, or a status from 400 — and, of what has no status, what was stopped |
| `durationMs` | The time the transfer took |
| `sentBytes`, `receivedBytes` | How much went and came |
| `startedAt` | When, in UTC |
| `error` | Why nothing usable came, as the transport says it |
| `excerpt` | The beginning of what an error status answered, up to 2000 characters |

A request tried again is a row per attempt. The rows are written once what made the requests is over — a response sent, a command ended, a message handled by a worker — or as soon as fifty wait; a request told after that, its answer let go late, is written at once.

Nothing is written while the application holds a transaction open: a row would share its fate, and one refused would take it down with it on PostgreSQL. The rows wait for its end — up to a thousand, past which they are written into it all the same.

What an error status answered is kept whether or not the code that asked read it.

## Reading it

```bash
bin/console remote-traffic:show                     # the last 24 hours per remote and host, then the 10 latest requests
bin/console remote-traffic:show --hours=1 --last=50
bin/console remote-traffic:show --remote=kraken --failed   # what kraken failed on, with what it answered
```

In code, `TrafficCallRepository`:

```php
$calls->findRecent(50, 'kraken', failedOnly: true);     // list<TrafficCall>, the last started first; '' for the requests no remote claims
$calls->findRecent(20, 'kraken', true, $from, $to);     // those started from $from and before $to: what it failed on around a moment
$calls->summarize(new DateTimeImmutable('-24 hours'));  // list<TrafficSummary>: calls, failures, average and longest time, bytes, per remote and host
$calls->countPerHour($from, $to, 'kraken');             // ['2026-12-19 14' => ['calls' => 120, 'failures' => 3], …]
```

## Keeping a secret out of it

Three rules apply in turn, the first two before the request reaches this bundle (`php-remote`'s `RemoteCall`):

1. the address loses its user and password, and the value of a query parameter named like a credential — `key`, `api_key`, `token`, `access_token`, `secret`, `signature`… — is replaced by `[redacted]`;
2. a remote names the secrets it asks with (`AbstractHttpRemote::getSecrets()`; the key of a configured client is named for it), and each is replaced wherever it shows: in the address, in the error, in what was answered;
3. what is left goes through the application's maskers — those it declares for its logs:

```yaml
wexample_symfony_security:
  redaction:
    query_parameters: ['session']
```

Headers and what was sent are never kept.

## Letting it expire

Every request is kept, so the table grows by as much as the application asks: its retention is what bounds it — thirty days, the policy `remote_traffic_calls` of `symfony-retention`, applied once a day with the others.

```bash
bin/console retention:list                          # what the application lets expire, and after how long
bin/console retention:apply remote_traffic_calls    # now, rather than tonight
```

## Turning it off

```yaml
wexample_symfony_remote_traffic:
  enabled: false     # or '%env(bool:REMOTE_TRAFFIC)%': read at each request
```

Nothing is kept any more; what is already there still reads. The remotes go on telling their requests to whoever else listens: `wexample_symfony_remote: { report_calls: false }` leaves the transport itself untouched — an option read when the container is built.

## Written from Python too

A Python process tells its own requests the same way (`wexample-remote`) and writes them in this table through `wexample-remote-orm`, whose entity is generated from what this package ships: `pseudocode/entity/traffic_call.yml` and `assets/data/entity/traffic_call.json`, the latter with its table and columns (`api:export:entities --with-orm`). Both languages redact a call by the same rules, so a row reads alike whoever wrote it.

A column changed here is exported again, or the Python entity writes the table as it was:

```bash
PKG=vendor/wexample/symfony-remote-traffic

php bin/console pseudocode:generate:pseudocode $PKG/pseudocode $PKG/src -r
php bin/console api:export:entities --source=$PKG/pseudocode/entity --output=$PKG/assets/data/entity --with-orm
```

The package's own test (`EntityExportTest`) exports it again from the code and fails while what is shipped differs; run with `WEX_EXPORT_ENTITIES=1`, it writes it in place.
