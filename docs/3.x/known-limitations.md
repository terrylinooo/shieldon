# Known limitations

[All documentation](README.md)

What Shieldon 3.x does not do, or does with a trade-off you should know
about before you rely on it.

- **Bans are per address, counts per network.** Temporary bans and
  escalation are per IP address, while the filters count IPv6 clients
  per `/64` (`shieldon.ipv6_prefix`). A client rotating addresses inside
  its `/64` trips the filters again at once, since the count is shared,
  but each new address gets its own ban. Keying bans on the network
  would also ban everyone sharing it, and a permanent ban on a `/64` is
  too blunt to be a default.
- **The firewall fails closed.** If the database is down, requests through
  the middleware fail instead of going through unchecked (see
  [Installation](installation.md#migrations)).
- **DNS lookups block a worker.** The trusted crawler and rDNS rules block a
  worker until the resolver answers. `config/shieldon.php` explains the
  budgets and caches that bound them; keep the resolver's timeout short
  (for example `options timeout:1 attempts:1` in `/etc/resolv.conf`, or a
  local caching resolver).
- **The MySQL upsert uses `VALUES(column)`**, deprecated since MySQL
  8.0.20 but still supported, so MariaDB and MySQL 5.7 keep working.
- **Components built in the panel** cannot read the query string or the
  body (a `Visitor` holds neither).
- **The pipeline is panel-only.** The REST API and the MCP server do not
  read or change the pipeline yet: use the
  [Rule components](rule-components.md) page or `shieldon:pipeline`.
- **Shieldon never changes the server's own firewall.** PHP must not
  run as root, so nftables and iptables are left alone by design. To drop
  banned clients before PHP runs, use the
  [edge firewalls](edge-firewalls.md), or [fail2ban](fail2ban.md) on a
  single server reached directly.

## See also

- [CHANGELOG.md](../../CHANGELOG.md).
