`symfony-remote-traffic` keeps the requests an application makes to its remotes, one row each: which remote, where it went, how it ended, how long it took, how much came back, and — when it failed — what the transport said or the beginning of what the remote answered.

The remotes tell their requests themselves (`symfony-remote`'s `report_calls`, which installing this bundle turns on): the php-api clients declared in configuration, the remotes asked over Symfony's HttpClient, and any other request sent through `http_client`, kept without a remote's name. This bundle writes them, reads them back — the latest, a sum per remote and host, a count per hour — and deletes them past a retention.

No credential is kept. A request comes already redacted by `php-remote` — the user and password of its address, the query parameters named like a credential, the secrets its remote declares —, then goes through the maskers the application declares for its logs (`symfony-security`).

What an SDK or a binary asks is not seen: only what leaves through php-api or Symfony's HttpClient is. A request that stalls and is given up on is kept as the failure it is, with what the wait said.
