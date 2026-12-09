# DUTC Network guide

DUTC Network adds three network tools to Pelican: Central Gateways, so server owners can use their own domains,
Firewall Health, which tests node and server ports, and game subdomains on Cloudflare with DNS records set per egg.

Needs Pelican 1.0.0-rc.4 or a later 1.x. It works on its own, with any theme. DUTC Servers and DUTC Theme, when
enabled, show a server's primary subdomain as its address. It can take over from the official Subdomains plugin.

## Install, update and uninstall

1. Go to Admin, Plugins and press Import.
2. Pick `dutc-network.zip`, then press Install.

To update, import the newer zip in the same way. Before you use each part:

- Central Gateways need Caddy 2 on each gateway, with its admin API reachable from the panel. Nothing else on that
  Caddy may listen on port 443.
- Subdomains need your domains on Cloudflare, and a Cloudflare API token with Zone Read and DNS Edit.
- The hourly firewall check and the ten minute gateway check run on Pelican's scheduler, so it must be running.

Uninstall drops the add-on's tables: gateways, custom domains, the UDP-only egg list, domains, subdomains, server
limits, primary domain choices and the per-egg record rules. Nothing in the add-on removes DNS records from Cloudflare
or routes from Caddy at uninstall. To clear those, delete the subdomains, custom domains and gateways first.

## Settings

Open Admin, Plugins, DUTC Network, Settings. Values are written to `.env`. A part that is off is not shown and does
nothing, and its saved data is kept. Pages turned on or off show from the next page load.

| Setting | .env name | Default | What it does |
| --- | --- | --- | --- |
| Central Gateways and Custom Domains | `DUTC_NETWORK_GATEWAYS` | On | Admin, Central Gateways and each server's Custom Domains page. |
| Firewall Health | `DUTC_NETWORK_FIREWALL` | On | Admin, Firewall Health and its hourly check. |
| Subdomains | `DUTC_NETWORK_SUBDOMAINS` | On | Domains, Subdomains, Subdomain Records and each server's Subdomains page. |
| Cloudflare API token | `DUTC_NETWORK_CLOUDFLARE_TOKEN` | Not set | Paste your own token here. Leave it empty to keep the saved one. |
| Subdomains each server may add | `DUTC_NETWORK_SUBDOMAIN_LIMIT` | 0 | The limit for servers without their own, 0 to 100. |
| Names nobody may take | `DUTC_NETWORK_RESERVED_NAMES` | `www,panel,node,billing,client,mail,ftp,api` | Reserved names, separated by commas. |

Create the token in your Cloudflare dashboard, My Profile, API Tokens, with Zone Read and DNS Edit on your domains.
Until one is saved here, the official Subdomains plugin's token is used (`SUBDOMAINS_CLOUDFLARE_TOKEN`, then
`CLOUDFLARE_TOKEN`). With the default limit of 0, owners do not see the Subdomains page until you raise the limit.
One value is `.env` only: `DUTC_LEGACY_RECORD_COMMENTS`, empty by default. It lists the comments of DNS records made
by an earlier version, separated by `|`, so those records are still updated and removed.

## Permissions

Give the role permissions in Admin, Roles. Root Admins have them all. Server owners always have the subuser
permissions. Give them to subusers on the server's Users page, under Custom Domains and Subdomains.

| Permission | What it allows |
| --- | --- |
| `viewList dutc_gateway`, `view dutc_gateway` | See Admin, Central Gateways. |
| `create dutc_gateway`, `update dutc_gateway`, `delete dutc_gateway` | Add a gateway. Edit, Push now and Remove header. Delete. |
| `viewList dutc_firewall` | See Admin, Firewall Health. |
| `update dutc_firewall` | Use Check now and UDP-only games. The other `dutc_firewall` boxes are not used. |
| `viewList dutc_subdomain`, `view dutc_subdomain` | See Admin, Domains, Admin, Subdomains and the Subdomains tab of a server. |
| `create dutc_subdomain` | Add domains and subdomains, and move from the Subdomains plugin. |
| `update dutc_subdomain`, `delete dutc_subdomain` | Write records again and Change limit. Remove domains and subdomains. |
| `update egg` (Pelican's own) | Open and change Admin, Subdomain Records. |
| `dutc_domain.read`, `dutc_domain.create` (subuser) | See a server's custom domains and their status. Add one. |
| `dutc_domain.update`, `dutc_domain.delete` (subuser) | Change the port a domain forwards to and check its DNS again. Remove one. |
| `dutc_subdomain.read`, `dutc_subdomain.create` (subuser) | See a server's subdomains. Add one, up to the server's limit. |
| `dutc_subdomain.update`, `dutc_subdomain.delete` (subuser) | Choose which subdomain is the primary domain. Remove one. |

## Central Gateways

A gateway is a Caddy server that serves customers' own domains from one stable address. Customers point their DNS at
it once, and the domain keeps working when the server moves node or port. Find it in Admin, Central Gateways, in the
same menu group as Nodes.

1. Press New gateway and type a Name. Owners see the name when they pick a gateway.
2. Public address: the hostname or IP address customers point their DNS at, for example `gw1.example.com`. Use a
   hostname if the IP may change.
3. Caddy admin API address: where the panel reaches Caddy's admin API, for example `http://203.0.113.10:2019`. Keep
   it on a private network, or behind a proxy that checks a header.
4. Header sent with every request (optional): one line in the form `Name: value`. Paste your own value. It is stored
   encrypted. When you edit the gateway later, leave it empty to keep the saved one.
5. Save. The panel pushes to Caddy at once as a connection test, and says the gateway "is up to date" or shows
   "Could not update" with the reason.

The Last push column shows Not yet, Done or Failed with the error. Each row has Push now (send the gateway its domains
again), Remove header (only when one is saved), Edit and Delete. Delete also deletes the gateway's custom domains and
takes the panel's routes off that Caddy if it can be reached.

The panel manages one HTTP server in Caddy, named `dutc`, on port 443. It replaces that on every push and leaves the
rest of the Caddy config alone. Caddy gets the HTTPS certificates. A domain is only sent once its DNS points at the
gateway. The panel pushes again when a server changes node or port or is deleted, and checks every domain's DNS and
pushes every gateway every ten minutes.

## Custom Domains

On a server, open Custom Domains. The page shows once an admin has added a gateway, and not while the server is
installing, suspended or moving. Owners can use it, and subusers with the `dutc_domain` permissions.

1. Press the add button (its tooltip is "Add a custom domain").
2. Domain: a domain or subdomain you own, for example `play.example.com`. For a bare domain such as `example.com`,
   your DNS host must allow a CNAME there (often called ALIAS or flattening), or use the gateway's IP address.
3. Pick a Gateway, then Forwards to: the server port visitors reach. It must serve a website (HTTP), such as a
   live map or a web panel. The gateway adds HTTPS in front of it.
4. Save, then create the record in the "DNS record to create" column at your DNS host. It is an A record when the
   gateway address is an IPv4 address, AAAA for IPv6, and CNAME for a hostname.
5. Also create the TXT record in the "TXT record to create" column: its name is `_dutc-domain.` in front of your
   domain, for example `_dutc-domain.play.example.com`, and its value is the domain's own code. It proves the domain
   is yours, so nobody else can take it on the panel. It is needed once: after it is seen you may remove it.
6. The domain goes live within ten minutes of both records showing up. Press Check DNS to check at once.

The Status column shows Live, Waiting for DNS, Port missing or Gateway not updated. Waiting for DNS says when the
TXT record has not been seen yet. Domains that were live before 2.0.0 count as proven and need no TXT record. Port missing means the port is
no longer on the server: edit the domain and pick another. Edit changes only the port. To change the domain or the
gateway, delete it and add it again. The domain is stored with a port number, so it follows the server to a new node
or IP while the server keeps that port.

## Firewall Health

Find it in Admin, Firewall Health, in the same menu group as Nodes. It tests, from the panel, whether each node's
Wings API, SFTP and every port given to a server accept a TCP connection. A port bound to every interface is tested at
the node's address. The check runs every hour and waits 2 seconds for an answer.

- Press Check now to test at once. The table says when it was last checked.
- Results are Open, Closed or filtered (nothing listens, or a firewall blocks it) and Not checked (UDP game).
- Press UDP-only games and pick the eggs under "Eggs whose ports are not checked". A TCP check says nothing about a
  game that only uses UDP, such as Minecraft Bedrock. Saving runs the check again.

The check shows what the panel can reach, not what players can reach. When the panel and a node share a host or a
private network, a port can show as Open here while it is closed to everyone else. To be sure, test from a device
outside your network.

## Subdomains

### Domains

In Admin, Domains (same menu group as Servers), press Add domain and type a domain that is on Cloudflare and that your
token can edit, for example `example.com`. It can be a subdomain itself, such as `games.example.com`. The panel looks
up its Cloudflare zone, or the nearest parent's. Remove is off while a domain has subdomains. Removing a domain only
makes the panel forget it. Nothing changes on Cloudflare.

### The server Subdomains page

On a server, open Subdomains. The menu badge shows used and allowed, for example `1 / 2`. The page shows once a domain
exists and the server's limit is above 0 (or it already has a subdomain), and not while it is installing or moving.

1. Press the add button (its tooltip is "Add a subdomain"). It is off when the server has all it may have.
2. Type a name, for example `play`: letters, digits and hyphens, up to 63, not starting or ending with a hyphen.
   A name whose full address is another of the panel's domains, or a parent of one, is refused ("is already used in
   DNS"). For example, with domains `example.com` and `mc.example.com`, the name `mc` on `example.com` is refused.
3. Pick the Domain if there is more than one, then save.

The panel creates the egg's DNS records on Cloudflare, DNS only (not proxied). DNS changes can take a few minutes to
reach every player. With more than one subdomain, Make primary picks the one shown as the server's address (the oldest
until one is chosen). The port is left off the address when the egg's records include an SRV record. Delete removes
the subdomain and its records. A name cannot be changed: delete it and add a new one.

### Admin, Subdomains and the per-server limit

Admin, Subdomains lists every subdomain with its server and where it points. Add subdomain adds one to any server, and
admins may go over a server's limit. Write records again rewrites one subdomain's records from its egg's rule.

To set one server's limit, open the server's admin page, Subdomains tab, and press Change limit. Enter 0 to 100, or
leave it empty for the default. The tab's heading shows the limit in use. Admins can also add and delete there.
Records are rewritten on their own when the server's primary port, node or egg changes, or when a port's IP, alias or
number changes. When a server is deleted, its subdomains and their records go too.

## Subdomain Records

Admin, Subdomain Records (same menu group as Eggs) sets which DNS records a subdomain gets, by egg, so users only type
a name. Pick a preset in the "Records for new subdomains" column:

- Automatic: A, plus SRV when the egg has an SRV feature. This is the default. The features are `srv-minecraft`,
  `srv-mumble`, `srv-factorio`, `srv-rust`, `srv-scpsl` and `srv-teamspeak`.
- A only (players add the port themselves).
- A + SRV for one game: Minecraft, Mumble, Factorio, Rust, SCP: Secret Laboratory or TeamSpeak.
- CNAME to the node's address.
- Custom records (Edit records). They are kept if you switch to a preset and back.

To write your own records, press Edit records on an egg. The list starts as a copy of what the egg makes now.

1. Press Add record and pick a type: A, AAAA, CNAME, SRV or TXT.
2. Name: must be `{$subdomain}` or end in `.{$subdomain}`. An SRV name starts with the service and protocol, for
   example `_minecraft._tcp.{$subdomain}`.
3. Fill in Content, or for SRV the priority, weight, port and target.
4. Save. The egg is set to Custom records. New subdomains get them at once. Existing ones change when you press
   Write records again in Admin, Subdomains, or when the server's port or egg changes.

| Placeholder | Stands for |
| --- | --- |
| `{$subdomain}`, `{$name}`, `{$domain}` | The full name (`play.example.com`), the part the user typed (`play`), the domain (`example.com`). |
| `{$host_ip}` | The server's public address: its IP, or what its alias or the node's address resolves to. |
| `{$ip}`, `{$ip_alias}`, `{$port}` | The primary allocation's IP, alias and port. |
| `{$port_2}`, `{$port_3}` and so on | The server's other ports, lowest first. |
| `{$node_fqdn}` | The node's address. `{$subdomain_target}` from the Subdomains plugin gives the same. |
| `{$env.NAME}` | A startup variable, for example `{$env.QUERY_PORT}`. |

## Moving from the official Subdomains plugin

1. Install DUTC Network next to the Subdomains plugin. Both can be on while you move.
2. In Admin, Subdomains, press "Move N from the Subdomains plugin", then Move them. The button shows while the
   plugin still has subdomains and you have `create dutc_subdomain`.

Its domains, subdomains and per-server limits move here, and each subdomain gets its egg's records. Players keep the
same addresses. Nothing changes unless Cloudflare answers for every domain first. The result lists each one as Moved
or Skipped (its domain or server is gone). If one says its records were not updated, press Write records again on it.
Afterwards the Subdomains plugin has none left and can be uninstalled.

## Troubleshooting

| What you see | What to do |
| --- | --- |
| "Could not reach the Caddy admin API" or "Caddy answered" | Check the admin API address and the header. The full error is under Last push. |
| "Waiting for DNS for" a domain | Create the records shown (the address record and the TXT record), then wait up to ten minutes or press Check DNS. |
| "The gateway could not be updated" | The domain is saved. An admin can see the reason in Admin, Central Gateways. |
| "That name belongs to the panel itself." | The name is the panel's, a gateway's or a node's own address. Use another. |
| "The Cloudflare token cannot see a zone for" a domain | Add the domain to Cloudflare, or give the token Zone Read on it. |
| "Cloudflare:" and a message | Cloudflare refused the request or gave no answer. The text is Cloudflare's own reason. |
| "That name is reserved.", "is already taken." or "is already used in DNS." | Pick another name. The last one means the zone has a record this add-on did not make, or the name is another of the panel's domains. |
| A warning that a record "was left out" | The server has no value for a placeholder, or the value is not valid. Fix the egg's records. |
| A warning that a record "was left as it is" | Another record has that name. To replace it, remove it on Cloudflare, then press Write records again. |
| "This server has no port yet, so its records were not made." | Give the server a primary port, then press Write records again. |
| "Set by the server environment, so not changed here" | Those values are set outside `.env`, for example by Docker. Change them there. |

## Known limits

- Subdomains work with Cloudflare only. Gateways work with Caddy 2 only.
- Firewall Health tests TCP only, from the panel. It cannot test UDP.
- The first visits to a new custom domain can fail for a few seconds while Caddy gets its certificate.
- International domain names must be entered in their `xn--` form.
- A record that already exists in the zone and was not made by this add-on is never changed or removed.
- A subdomain's records are its own name and the names under it (such as `_minecraft._tcp.play.example.com`), except
  names at or under another subdomain or domain of the panel. Those are never changed or removed by this subdomain.
- A custom domain is proven once. If its owner later loses the domain, the panel keeps serving it until the server
  owner deletes it. Someone who adds a domain first holds it on the panel until they delete it, even unproven: an
  admin can delete it on that server's Custom Domains page.
- The TXT record is looked up with the server's own resolver, which can remember an early "no such name" for a while.
