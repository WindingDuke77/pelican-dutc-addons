# DUTC Network

Network tools for [Pelican](https://pelican.dev). Part of
[DUTC add-ons by WindingDuke77](https://github.com/WindingDuke77/pelican-dutc-addons). GPL-3.0, credit kept (see
`LICENSE` and `NOTICE.md`).

## What it adds
- **Central Gateways**: Caddy servers the panel manages, so customers point their own domains at one stable address
  and keep working when a server moves node or port. Add gateways in Admin, Central Gateways (the Caddy admin API
  address, and an optional header for it). Owners add domains on their server's Custom Domains page, pick a port, and
  see the DNS record to create. The panel pushes the config to Caddy once the domain's DNS points at the gateway, and
  again whenever the server moves; Caddy gets the certificates.
- **Firewall Health**: checks from the panel that each node's Wings API, SFTP and every assigned port accept
  connections, hourly and on demand. Ports of UDP-only games are marked as not checked. When the panel and a node share
  a machine, an open result there does not prove the internet can reach it.
- **Subdomain Records** (with the official Subdomains plugin): per egg, which DNS records a subdomain gets, by default an
  A record plus an SRV record for Minecraft and other games with an SRV feature, so players need no port. **Edit
  records** sets an egg's own A, AAAA, CNAME, SRV and TXT records, with placeholders such as `{$subdomain}`,
  `{$host_ip}`, `{$port}`, `{$port_2}` (the server's next port) and `{$env.QUERY_PORT}` (a startup variable). Each
  domain shows the address and port it points at, and records follow when the server's port changes.

## Permissions
Admin pages use the role permissions `dutc_gateway` and `dutc_firewall`. Custom Domains has its own subuser
permissions (`dutc_domain` read, create, update and delete).

## Install
Admin, Plugins, Import, pick `dutc-network.zip`, then Install. Each gateway needs Caddy 2 with its admin API reachable
from the panel, and nothing else on that Caddy listening on port 443. The first visits to a new domain can fail for a
few seconds while Caddy gets its certificate.

## Works with
Pelican 1.0.0-rc.4 or a later 1.x, any theme. Works on its own; Subdomain Records needs the Subdomains plugin.
