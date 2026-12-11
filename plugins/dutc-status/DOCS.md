# DUTC Status guide

DUTC Status adds a status page to your panel, and, if you allow it, one for each person. It shows what works, what is
down, and how it has been for 90 days. It is locked with a PIN that each device enters once, and it gives away no names
or addresses.

Needs Pelican 1.0.0-rc.4 or a later 1.x. It works on its own, with any theme.

## Install, update and uninstall

1. Go to Admin, Plugins and press Import.
2. Pick `dutc-status.zip`, then press Install.
3. Open Admin, Status Pages, edit the page, and set a PIN on the Settings tab, under Lock. Nobody can open the page
   before that.
4. On the What it shows tab, turn on Shown for the servers you want on the page.

Pelican's scheduler must be running (the cron entry from Pelican's install guide). Without it nothing is checked.
"Background jobs" also needs the queue worker, because that is what it checks.

To update, import the newer zip in the same way. From 1.0.0, the PIN, title, domain and history move to the main page
as they are: devices that were unlocked stay unlocked.

Uninstall drops the add-on's tables (`dutc_status_pages`, `dutc_status_items`, `dutc_status_samples`,
`dutc_status_days`, `dutc_status_incidents`, `dutc_status_people`, `dutc_status_posts`, `dutc_status_maintenance` and
`dutc_status_settings`), so the history, PINs, notices, alert settings, server maintenance, people's pages and uploaded
logos are lost. If you installed the helper for people's domains, remove it first:
`sudo bash <panel>/plugins/dutc-status/resources/host/install.sh uninstall`.

## Settings

Open Admin, Plugins, DUTC Status, Settings. The values are written to `.env`.

| Setting | .env name | Default | What it does |
| --- | --- | --- | --- |
| The panel's own page | `DUTC_STATUS_MAIN` | On | Off: `/status` and its domain show nothing. The history is kept. |
| Where page domains point | `DUTC_STATUS_TARGET` | Empty | The name the DNS records point at. Empty is the panel's own address. |
| Who can have a page | `DUTC_STATUS_WHO` | Nobody | Nobody, people with the roles chosen (`DUTC_STATUS_ROLES`, role ids), or everyone. |
| Pages per person | `DUTC_STATUS_PAGES` | 1 | |
| Servers per page | `DUTC_STATUS_SERVERS` | 25 | Lowering it hides the last rows of bigger pages within a minute. |
| Always ask for a PIN on people's pages | `DUTC_STATUS_FORCE_PIN` | Off | On: nobody can make their page public. |
| People may use their own domain | `DUTC_STATUS_OWN_DOMAINS` | On | Off: people's domains stop working at once and the Domain tab goes from their pages. |
| Alerts | `DUTC_STATUS_ALERTS` | On | Off: no page sends alerts, and the Alerts tab goes. |
| Notices and maintenance | `DUTC_STATUS_POSTS` | On | Off: the Notices table goes and nothing written shows. Maintenance no longer pauses rows. |
| Players for more games | `DUTC_STATUS_PLAYER_COUNTER` | On | Asks Player Counter for player numbers, when that plugin is on. |
| Badge and news feed | `DUTC_STATUS_FEEDS` | On | `badge.svg` and `feed.xml` on pages without a PIN. |
| Server maintenance | `DUTC_STATUS_MAINTENANCE` | On | Off: the Maintenance buttons and notices go, and no server counts as in maintenance. |

Everything else belongs to a page: Admin, Status Pages, edit, then the Settings tab.

### Look

| Field | What it does |
| --- | --- |
| Title | The heading and the browser tab. |
| Light or dark | As the visitor's device is set, or always light or dark. A background colour of its own decides instead. |
| Text under the title | Up to 500 characters. Only shown after the PIN. |
| Accent and background colour | Empty keeps the page's own. Text is kept readable on the background. |
| Logo and browser tab icon | The panel's (DUTC Panel's Branding first, then Pelican's), an upload (PNG, JPG, WebP or GIF, 1 MB), or none. |
| Footer text and link | Optional, shown at the bottom after the PIN. |
| What it shows | Machines, certificates, backups and player counts, each on or off. |

Uploaded logos are kept in the panel's private storage, not in its public folder, and are only sent by the page.

### Lock

| Field | What it does |
| --- | --- |
| Ask for a PIN | Off makes the page public: anyone with the address sees it. |
| PIN | 6 to 12 digits. Easy ones such as 111111 or 123456 are refused. Leave it empty to keep the saved one. |

The PIN is kept as a hash in the database. It cannot be read back, only replaced.

### Alerts

| Field | What it does |
| --- | --- |
| Discord webhook | In Discord: Server Settings, Integrations, Webhooks, New Webhook, Copy Webhook URL. Only Discord's own addresses are taken. Nobody is pinged. |
| E-mail addresses | Main page: up to 5. A person's page: their account's address, on or off. Uses the panel's mail settings. |
| A notification in the panel | Main page: every admin who may change status pages. A person's page: its owner. |
| Wait before telling | 2 minutes unless changed. A problem over by then sends nothing. |

**Send a test** sends a test to what is saved (3 every 10 minutes). The webhook is kept encrypted. Alerts go through
the queue; when Background jobs is down, or the worker is busy with a job, they are sent straight away instead.

What is down together goes in one message, and another follows when it works again. Rows under maintenance send
nothing.

## The PIN

- A device enters it once and then stays unlocked. The memory lasts 400 days and starts again with each visit.
- To lock a device again, clear the page's cookies in its browser.
- A new PIN signs every device out at once.
- After 5 tries from one address in 15 minutes, the page waits up to 15 minutes before it takes another from that
  address. Each page counts its own tries, and each visitor's address its own, so a stranger cannot lock others out.

## Permissions

| Permission | What it allows |
| --- | --- |
| `viewList dutc_status` | Open Admin, Status Pages. |
| `create dutc_status` | Add a check. |
| `update dutc_status` | Rename a row, move it, turn Shown on or off, and change a page's look, PIN and domain. |
| `delete dutc_status` | Delete a check that was added, or a person's page. |
| Server permission "Update Server Name" (`settings.rename`) | Put that server in maintenance, and end it. Owners and admins who may change the server always can. |

Give them in Admin, Roles. Root Admins always have them. Admin, Status Pages shows real server and node names to the
admin, whichever nodes the role allows. Settings needs Pelican's own plugin permission.

On a server's Users page, subusers can be given **Show this server on their own status page** (`dutc_status.show`),
under Status Pages. The owner of a server never needs it.

## People's own pages

Off until you choose who may have one, in Admin, Plugins, DUTC Status, Settings.

- People open **Status pages** in their account menu (top right), press **New status page**, and pick a short name.
  Their page is at `/status/short-name`, or under the main page's own domain.
- **Add a server** lists the servers they own, and those where they are a subuser with the permission above. An
  admin's page follows the same rule: being an admin does not put other people's servers on it.
- A new page asks for a PIN until its owner sets one or makes it public. It has the same Look and Lock tabs as the
  main page. Machines, certificates and checks of other addresses are for the main page only.
- Backups show only for servers where the owner may see backups.
- When someone loses the permission or the server, it leaves their page within a minute. When they may no longer have
  pages, their pages stop being shown; nothing is deleted.

Admin, Users, a person, **Status pages** lists their pages and has **Change for this person**: allow or stop them
whatever the settings say, and give them another number of pages or servers. Admin, Status Pages lists every page;
**Turned off** hides one page.

## Admin, Status Pages

Each page has three tabs: **What it shows**, **Notices** and **Settings**. On the panel's own page, the panel, every node and every server get a row on their own. Nodes are shown straight away. Servers are hidden until
you turn on **Shown**, and are only checked while they are shown.

Press Edit on a row to change:

- **Name on the page** and **Small text below it**. Visitors read these, so leave out names of people and machines. A
  server starts with the name of its egg and a number, a node as "Location" and a number.
- **Heading it goes under** and **Order**. Rows with the same heading are grouped. Lower numbers come first.
- **Should always be running** (servers). On, a stopped server counts as down. Off, it shows as Off and is no problem.
- **Ask the game itself** (servers). Asks a Minecraft server how many people play, and notices one that runs but does
  not answer. On from the start for Minecraft eggs.

**Add a check** adds a web page (its address and the answer code that means it works) or a port (a host, a port and,
if you like, what its greeting starts with, such as `220` for a mail server). These are read from the panel's own
machine, so they can reach whatever it can. Only give `create` and `update` to people you trust with that.

## Notices and maintenance

Each page has a **Notices** tab, also on people's own pages. **Write one** and pick:

- **Notice**: news, shown from its start until you take it down (or until the time you set).
- **Problem**: something is wrong and you are on it. **Add an update** as you go, then press **Fixed**.
- **Maintenance**: planned work with a start and an end. Its rows (or the whole page, if you tick none) show as
  Maintenance, count no down time and send no alerts. A problem a row had is closed when maintenance starts.

Visitors see notices and open problems at the top, planned maintenance below what is down now, and problems and
maintenance of the last 14 days at the bottom. Times are typed in your own time zone (your account settings).

## Server maintenance

Put one server in maintenance while you work on it, for example to update its mods.

- Press **Maintenance** at the top of the server's Console. Admins also have it on Admin, Servers, edit, and on each
  server row in Admin, Status Pages. It needs "Update Server Name" (`settings.rename`); owners and admins who may
  change the server always have it.
- Write a message if you like, and pick when it ends. Without an end time it lasts until someone presses **End
  maintenance**. At the end time it ends by itself within a minute.
- Meanwhile its rows on every status page show as Maintenance, with the message and the end time. That counts no down
  time and sends no alerts. A problem the row had is closed quietly.
- The owner and subusers see a notice with the message on the server's pages.
- Starting and ending it are in the server's activity log.

Visitors read the message, so leave out names and addresses. After it ends, the row shows its real state at the next
check, within a minute.

Other add-ons can ask whether a server is in maintenance with `WindingDuke77\DutcStatus\Maintenance::active($server)`,
for example to hold back their own alerts. It is false while Server maintenance is off in the settings.

## What visitors see

- A summary at the top, notices and open problems, what is down now and planned maintenance.
- Each row with its state, its response time, and one bar a day. Green had no problems, yellow a short one, red a longer
  one, grey no data.
- Running servers with their processor and memory use, how long they have run, and players.
- Machines, backups, certificates, and problems of the last 14 days.

The page refreshes itself once a minute, and follows the visitor's light or dark setting.

A page without a PIN also has a **badge** (`badge.svg`: its state and uptime, to put on a website or in a README) and
a **news feed** (`feed.xml`: notices and problems, for a feed reader or a Discord feed bot), after the page's address,
for example `https://status.example.com/badge.svg`. The Lock tab shows both addresses. Locked pages have neither.

What they never get: addresses, host names, ports, ids, server names, user names, player names or the text of an error.
The page itself holds no data until the PIN is entered, search engines are told not to list it, and no other site can
show it inside its own.

## Its own domain

The main page is always at `/status` on the panel. To give it a name of its own, open the page's Settings tab, Domain:

1. Type the name, for example `status.example.com`, and save.
2. Add the record shown where your domain's DNS is kept. Each part has a copy button. A CNAME is simplest; where your
   DNS does not allow one, the A (and AAAA) records shown instead do the same.
3. Press **I have added them**. Three lights show what works: DNS found, Certificate ready, Page opens. A red light says
   what is missing. Nothing is looked up before you press it, because asking too early makes some routers remember "no
   such name" for a while.
4. If the web server does not know the name yet, open "If the web server does not know the name yet": it has the
   certificate command and the lines for nginx, Caddy and Apache, filled in for this panel.

On that name only the status page can be reached. The panel's sign-in page and API answer "There is no page here."
there. The DNS record still shows visitors the machine's IP address, unless a proxy such as Cloudflare is in front.

### People's domains

People can give their own pages a domain too, on the same Domain tab. They add two records:

- a CNAME (or A and AAAA records) that points the name at the panel, and
- a TXT record at `_dutc-status.` plus their name, holding the page's code. That proves the name is theirs, so nobody
  can take a name they do not control, such as the panel's mail server.

When they press **I have added them** and both are right, the name is proven and served at once. The panel's own name,
node names and DUTC Network's names are refused. With Cloudflare they need the grey cloud (DNS only). The panel looks
again each night; a name whose records are wrong three nights running stops being served.

The web server still needs a certificate and a site for each name. The helper does that by itself (below); without
it, an admin opens the person's page in Admin, Status Pages, where the Domain tab has the lines to add by hand.

### The helper (nginx)

Run this once on the panel's machine, as root:

```
sudo bash /var/www/pelican/plugins/dutc-status/resources/host/install.sh
```

It needs nginx, certbot, cron and python3. Let's Encrypt asks once for an e-mail address (optional) and for you to
agree to its terms. If nginx has more than one PHP, it asks you to name the panel's, for example
`--php unix:/run/php/php8.4-fpm.sock`.

- It copies itself to `/usr/local/lib/dutc-status`, where only root can change it, and runs from `/etc/cron.d` each
  minute. Run the same command again after updating the add-on.
- Each run asks the panel (as the panel's own user) which domains it serves, checks each one points here, gets a
  certificate and writes `/etc/nginx/conf.d/dutc-status.conf`. If `nginx -t` fails, the old file comes back, and a
  name nginx refuses waits on its own while the others carry on. A very long name can need
  `server_names_hash_bucket_size 128;` in nginx's `http` block; the person's Domain tab shows nginx's reason.
- A name another nginx site already has is left alone. A failed answer changes nothing, and a name is removed only
  after an hour of being gone.
- Its certificates are kept in `/etc/dutc-status/letsencrypt` with their own daily renewal, so your other certbot
  hooks never run for them.
- The Settings say when it last ran, and each person's Domain tab shows how their certificate is doing.
- `sudo bash .../install.sh uninstall` removes it, its nginx file and its certificates.

### Caddy

Caddy can get the certificates itself. Ask the panel which names are allowed, and give Caddy a site for any name (put
the same `root` and `php_fastcgi` as the panel's own site):

```
{
    on_demand_tls {
        ask https://panel.example.com/status/ask
    }
}

https:// {
    tls {
        on_demand
    }
    root * /var/www/pelican/public
    rewrite * /index.php
    php_fastcgi unix//run/php/php8.4-fpm.sock {
        env DUTC_STATUS_SITE 1
    }
}
```

`/status/ask?domain=name` answers yes only for a domain the panel serves. `DUTC_STATUS_SITE` tells the panel that a
request came through a status site, so a name that has lost its page answers "There is no page here.", never with the
panel.

## How checking works

- Once a minute, on Pelican's scheduler. A check that fails is tried again after 2 seconds before it counts as down.
- The main page gets 25 seconds each minute, then people's pages share 25 more. A row not reached in time keeps its
  last state and is checked first the next minute.
- Background jobs is up when the queue ran the add-on's heartbeat in the last 10 minutes, or while one job holds the
  worker: other add-ons have jobs (file syncs, backups) that run for up to an hour. A job running for over 2 hours
  counts as stuck, so the row goes down.
- A Minecraft server is not asked when its node does not answer; it shows as unknown then, next to the node that is
  down.
- Each node gets two small requests, for all its servers together. A node in maintenance mode shows as Off.
- A problem starts at the first failed minute and ends at the first good one. It is listed for 14 days, and daily
  figures are kept for 90 days.
- When every node, web page and port fails at once and the internet cannot be reached either, the panel's own
  connection is the likely cause. The page then says checks are paused, and nothing is counted as down.
- Certificates are read twice a day.
- Players: Minecraft (Java) servers with Ask the game itself are asked directly. Other running games are asked through
  the Player Counter plugin, when it is on and has a query for the egg. Only the two numbers are kept. A game that does
  not answer is asked again after 10 minutes, and never counts as down for that.

## Troubleshooting

| What you see | What to do |
| --- | --- |
| "No PIN has been set yet." | Set one on the page's Settings tab, under Lock. |
| "First check is running" for longer than a few minutes, or "Checks are paused" | Check that Pelican's scheduler is running. |
| Background jobs is down | Check the queue worker (`pelican-queue`). A job that has run for over 2 hours also counts as down. |
| File transfer of a location is down | The panel cannot reach the node's SFTP address and port. Look at the node's SFTP alias. |
| A server you want is missing | Turn on Shown on the page's What it shows tab. |
| A Minecraft server runs but shows as down | The panel cannot reach its port. Open it in the firewall, or turn off Ask the game itself. |
| The own domain opens the panel or an error | Press I have added them on the Domain tab and follow the red light. |
| A person's domain says "Proven yours: Not yet." | The TXT record is missing or holds another page's code. Copy it again from the Domain tab. |
| A person's certificate never comes | Run the helper by hand (`sudo python3 /usr/local/lib/dutc-status/helper.py run`); it says what is wrong. |
| You forgot the PIN | Set a new one. Every device enters it again. |
| Nobody sees Status pages in their account menu | Choose who may have a page in the settings, or allow the person in Admin, Users. |
| A person cannot add a server | They need to own it, or be its subuser with "Show this server on their own status page". |
| A server vanished from a person's page | They lost that permission or the server. |
| "Set by the server environment, so not changed here" after saving | Those values are set outside `.env`, for example by Docker. Change them there. |
| A game server that answers very slowly | It gets 5 seconds and 1 MB at most, then counts as not answering. |
| No Discord message | Press Send a test on the Alerts tab. "Discord did not take it" means the webhook was deleted or copied wrong. The panel's log says "a Discord alert was not taken" with Discord's answer code. |
| No alert e-mail | Check the panel's mail settings (Admin, Settings, Mail). |
| No players for a game other than Minecraft | Turn on Player Counter and give the egg a query there. Its server must not listen on `0.0.0.0` only. |

## Known limits

- The page is part of the panel. When the panel or its machine is down, so is the page. A page that must survive that
  has to run on another machine.
- Alerts come from the panel too: when the panel itself is down, nothing is sent.
- Nodes are checked one after another. Many rows that are slow at once can fill the main page's 25 seconds, so some
  rows are then checked every second or third minute.
- While a long job holds the queue worker, Background jobs shows as up, even if the worker would not take the next job.
- Tries at the PIN are counted per address. Behind a proxy that the panel does not trust, every visitor has the
  proxy's address and shares one count.
- Players: Minecraft (Java) directly, other games only through Player Counter.
- History starts when the row is first shown.
