# DUTC Network

Network tools for [Pelican](https://pelican.dev). Part of
[DUTC add-ons by WindingDuke77](https://github.com/WindingDuke77/pelican-dutc-addons). GPL-3.0, credit kept (see
`LICENSE` and `NOTICE.md`).

Full guide: [DOCS.md](DOCS.md).

## What it adds
- **Central Gateways**: Caddy servers the panel manages, so customers point their own domains at one stable address
  and keep working when a server moves node or port. Add gateways in Admin, Central Gateways (the Caddy admin API
  address, and an optional header for it). Owners add domains on their server's Custom Domains page, pick a port, and
  see the DNS record to create. The panel pushes the config to Caddy once the domain's DNS points at the gateway, and
  again whenever the server moves; Caddy gets the certificates.
- **Firewall Health**: checks from the panel that each node's Wings API, SFTP and every assigned port accept
  connections, hourly and on demand. Ports of UDP-only games are marked as not checked. When the panel and a node share
  a machine, an open result there does not prove the internet can reach it.
- **Subdomains**: easy addresses such as `play.example.com` for game servers, on Cloudflare. Add your domains in
  Admin, Domains. Owners add subdomains on their server's Subdomains page, up to its limit (a default in the
  settings, or per server on the server's admin page, Subdomains tab, where admins can also add them), and pick which
  one is shown as the server's address. Admin, Subdomains lists them all. Records follow the server when its port, IP
  or egg changes, and go when the subdomain or server does.
- **Subdomain Records**: per egg, which DNS records a subdomain gets, by default an A record plus an SRV record for
  Minecraft and other games with an SRV feature, so players need no port. **Edit records** sets an egg's own A, AAAA,
  CNAME, SRV and TXT records, with placeholders such as `{$subdomain}`, `{$host_ip}`, `{$port}`, `{$port_2}` (the
  server's next port) and `{$env.QUERY_PORT}` (a startup variable).
- **Moving from the official Subdomains plugin**: Admin, Subdomains, Move takes over its domains, subdomains and
  limits without changing any address; the plugin can then be uninstalled.

## Permissions
Admin pages use the role permissions `dutc_gateway`, `dutc_firewall` and `dutc_subdomain`. Custom Domains and
Subdomains have their own subuser permissions (`dutc_domain` and `dutc_subdomain`: read, create, update, delete).

## Settings
Admin, Plugins, DUTC Network, Settings turns Central Gateways, Firewall Health and Subdomains on or off, and holds the
Cloudflare API token (Zone Read and DNS Edit), the default number of subdomains per server and the names nobody may
take. Until a token is saved there, the official Subdomains plugin's token is used.

## Install
Admin, Plugins, Import, pick `dutc-network.zip`, then Install. Each gateway needs Caddy 2 with its admin API reachable
from the panel, and nothing else on that Caddy listening on port 443. The first visits to a new domain can fail for a
few seconds while Caddy gets its certificate.

## Works with
Pelican 1.0.0-rc.4 or a later 1.x, any theme. Works on its own.
