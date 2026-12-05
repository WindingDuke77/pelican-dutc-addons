# DUTC add-ons for Pelican

**DUTC add-ons by WindingDuke77** ([github.com/WindingDuke77/pelican-dutc-addons](https://github.com/WindingDuke77/pelican-dutc-addons))

Nine free add-ons that give a [Pelican](https://pelican.dev) panel the features hosting companies usually pay for:
fleet metrics, gateways for customer domains, a server splitter, a backup explorer, email templates, single sign-on,
a migrator, game tools, a status page and a full dark theme. Each one installs and works on its own; pick the ones you want. Each
has a Settings button in Admin, Plugins to turn its parts on or off, including any extra that uses another add-on or
plugin.

| Add-on | What it adds |
|---|---|
| [DUTC Theme](plugins/dutc-theme) | A dark slate theme: server cards, sidebar with a live server summary, grouped server menu, roomier console, phone layout. |
| [DUTC Files](plugins/dutc-files) | A 7-day file trash, Git clone and pull, Quick Access, a folder tree, folder upload, hidden files, SFTP details. |
| [DUTC Servers](plugins/dutc-servers) | Server Details with a version switcher and graphs, favourite servers, an always-visible Kill, backup and subuser overviews, reduced logging per subuser, Server Splitter, Backup Explorer. |
| [DUTC Admin](plugins/dutc-admin) | Egg Catalog, Egg Variables, Tags, game Packages, Clone, Egg Switching, Redaction Rules, Locations and a Migrator from Pterodactyl or Pelican. |
| [DUTC Panel](plugins/dutc-panel) | Branding (name, logos, colour, footer), custom CSS and JavaScript, email templates, an email log, WHMCS single sign-on. |
| [DUTC Network](plugins/dutc-network) | Central Gateways for customer domains, Firewall Health, and game subdomains on Cloudflare with per-egg DNS records (A plus SRV). |
| [DUTC Metrics](plugins/dutc-metrics) | Fleet-wide usage, peaks and headroom by node, location, egg and tag, and usage history on every server. |
| [DUTC Games](plugins/dutc-games) | Mod Library, GMod Backdoor Scanner, Steam Workshop tools, FiveM versions, Rust and Hytale plugin managers, FastDL. |
| [DUTC Status](plugins/dutc-status) | Status pages for the panel and for each person, showing nodes, servers and your own checks, with 90 days of uptime, your own look and domain, alerts, notices and maintenance, locked with a PIN each device enters once. |

Each add-on's own README lists its pages, permissions and limits.

## Requirements
Pelican 1.0.0-rc.4 or a later 1.x (each `plugin.json` asks for `^1.0.0-rc.4`, so Pelican skips them on 2.x instead of
breaking pages). The theme needs Node.js and yarn on the panel host to build its CSS; the Docker image has them.
Metrics, the status page, the trash clean-up and gateway resyncs need Pelican's scheduler (the cron entry from Pelican's install guide).
Plugin installs, Backup Explorer, FastDL, the backdoor scanner, e-mails and the theme's rebuild run on Pelican's queue
worker (the Docker image runs one; on a host it is the `pelican-queue` service from Pelican's guide).

On Docker, a new panel image brings its own built CSS without the theme's. The theme notices and rebuilds it in the
background on the next page view (a minute or two, unstyled meanwhile), as long as the queue is not `sync`.

## Install
From the [Pelican hub](https://hub.pelican.dev/plugins) (each add-on is listed under its own name, for example
`dutc-theme`): install it from your panel's Admin, Plugins, and the panel tells you when an update is out.

Or download the zips from the [latest release](https://github.com/WindingDuke77/pelican-dutc-addons/releases), then in
your panel go to Admin, Plugins, Import, pick a zip and press Install. Update the same way: import the new zip over the
old one. After installing the theme, choose it in Admin, Settings, Default theme.

The hub takes one plugin per repository, so it reads each add-on from its own copy, `pelican-<add-on>` (for example
[pelican-dutc-files](https://github.com/WindingDuke77/pelican-dutc-files)), and the theme from this repository's
`hub/dutc-theme` branch. Each release rebuilds the `hub/<add-on>` branches with that add-on alone, and `hub-sync.sh`
copies them to those repositories.

To build a zip yourself from a clone of this repository:

```bash
git archive --format=zip --prefix=dutc-files/ -o dutc-files.zip HEAD:plugins/dutc-files
```

### Over SSH (panel installed on the host)
`deploy.sh` runs the checks, copies one add-on, installs or updates it, runs its migrations, rebuilds theme assets and
restarts the queue worker. It needs SSH access with passwordless sudo and PHP on the host. Before an add-on with
migrations, it saves the database: a copy of SQLite, or a `pg_dump` of PostgreSQL (needs `pg_dump` on the host). Take
your own backup on MySQL or MariaDB.

```bash
PELICAN_HOST=admin@panel.example.com bash deploy.sh dutc-files
```

## Admin roles
Root Admins can use everything. Other admin roles get each page through permissions in Admin, Roles: the `dutc_*`
permissions each add-on lists, plus Pelican's own where an add-on changes Pelican data (for example `import egg` for the
Egg Catalog, `update settings` for anything that writes `.env`, `create server` for Packages and Clone).

## Checks
```bash
php tests/run.php /var/www/pelican
php plugins/dutc-servers/tests/checks.php /var/www/pelican
```
Plain PHP checks for the rules that decide what gets through: download addresses, file paths, archive entries, log
redaction, colours, DNS records, gateway config, metrics maths, the splitter's sums, and that no migration links to
Pelican's tables with a key type MySQL and MariaDB refuse. They use a Pelican install's
autoloader. `deploy.sh` runs the shared ones and the add-on's own before every deploy.

## How they hook into Pelican
Nothing in Pelican's own files is edited. The add-ons use Pelican's plugin and theme APIs, render hooks, custom header
actions and widgets, table modification hooks, model events, a view path placed before Pelican's for the server cards,
a subclass of Filament's navigation manager for the server menu, and a subclass of Pelican's file list page. These lean
on Pelican and Filament class names and markup, so check the main pages after a panel update. If a page breaks,
disable that add-on in Admin, Plugins.

## Known limits
- Tested on Pelican 1.0.0-rc.4 with Wings 1.0.0-rc.3: installed on SQLite, MySQL 8.4, MariaDB 10.6 and 10.11 and
  PostgreSQL 17, on a host (nginx, php-fpm) and in the Docker image behind a reverse proxy and Cloudflare, one node.
  Each add-on was also tested on its own, disabled and uninstalled. Not tested: more than one node, Firefox and Safari.
- Behind Cloudflare's proxy a request is cut off after 100 seconds. Git clone, Mod Library, uMod and FiveM installs wait
  for the node to finish the download, so a very large one can show an error there while the node still completes it.
- Text added by the add-ons is English only; Pelican's own labels stay translated.

## Licence
GPL-3.0 (see `LICENSE`) with one additional term under section 7(b): copies and modified versions keep the credit
"DUTC add-ons by WindingDuke77", a link to this repository and the author in each `plugin.json` (see `NOTICE.md`).
