# DUTC Status

A status page for [Pelican](https://pelican.dev). Part of
[DUTC add-ons by WindingDuke77](https://github.com/WindingDuke77/pelican-dutc-addons). GPL-3.0, credit kept (see
`LICENSE` and `NOTICE.md`).

Full guide: [DOCS.md](DOCS.md).

## What it adds
- **A status page** at `/status`, or on a domain of its own such as `status.example.com`. It shows the panel, its
  database and queue, every node, the servers you pick and any web page or port you add, with response times, 90 days
  of uptime, problems now and in the last 14 days, machine load, backups and certificates.
- **Your own look**: the panel's logo or one you upload, a title, a text under it, a footer, colours, and light or dark.
- **Easy domain setup**: the DNS record to copy, lights that show what works, and the lines for nginx, Caddy or
  Apache. People can use their own domain too, proven with a TXT record; a small helper gets its certificate.
- **A PIN** that each device enters once. A new PIN signs every device out. Wrong tries are limited.
- **No names by default**: nodes are called "Location 1" and servers after their game ("Paper 1"). Visitors only get
  the labels you choose and numbers, never addresses, server names or player names.
- **Pages for people**: when you allow it, people make their own page in their account menu and add the servers they
  own, or where they are a subuser with the permission "Show this server on their own status page".
- **Admin, Status Pages** to choose what is shown, rename it, add your own checks, and change the look, PIN and domain.
  Admin, Users has a Status pages tab to allow, stop or limit one person.
- **Alerts** to Discord, e-mail or the panel when something goes down and works again, after a wait you choose.
- **Notices and maintenance**: post news, write updates on a problem, and plan maintenance that counts no down time.
- **Server maintenance**: owners and admins put one server in maintenance from its Console, with a message and an end
  time. Its rows show Maintenance, count no down time and send no alerts, and its users see a notice.
- **Players for more games** through the Player Counter plugin, when it is on. Numbers only.
- **A badge and a news feed** for pages without a PIN.

Everything is checked once a minute by Pelican's scheduler, never while a visitor waits. The page is part of the panel,
so it is down when the panel is down.

## Permissions
Admin, Status Pages uses the role permissions `dutc_status` (view, create, update, delete). Root Admins always have them.
Subusers get one more server permission, "Show this server on their own status page" (`dutc_status.show`).

## Settings
Admin, Plugins, DUTC Status, Settings turns the panel's own page on or off, sets where page domains point, and says
who may have a page of their own, how big, and whether it may have its own domain. Each extra has its own switch. A
page's PIN, look, domain and alerts are on the page itself, in Admin, Status Pages. For people's domains with nginx, run the helper once as root:
`sudo bash <panel>/plugins/dutc-status/resources/host/install.sh` (see DOCS.md, also for Caddy).

## Install
Admin, Plugins, Import, pick `dutc-status.zip`, then Install, then set a PIN in Admin, Status Pages, Lock. Pelican's scheduler and
queue worker must be running (both are in Pelican's install guide).

## Works with
Pelican 1.0.0-rc.4 or a later 1.x, any theme. Works on its own.
