# DUTC Theme

A dark slate theme for [Pelican](https://pelican.dev). Part of
[DUTC add-ons by WindingDuke77](https://github.com/WindingDuke77/pelican-dutc-addons). GPL-3.0, credit kept (see
`LICENSE` and `NOTICE.md`).

Full guide: [DOCS.md](DOCS.md).

## What it adds
- Server cards with a status dot, address and node, CPU, memory, disk and players (with the Player Counter plugin).
- A sidebar on the server list, and on server pages a live summary of the server above its menu.
- The server menu in groups: System, Management, Advanced and Tools.
- A roomier console: uptime, command history, a pop-out window, a console you can drag taller, and a clear
  monospace font.
- A server count in the list heading, an Admin Area shortcut and a "host - version" line under each page.
- A phone layout.

Only users who see this theme (their choice, or the panel default) get its cards, menu and dark mode. Everyone else
keeps Pelican's own look.

## Settings
Admin, Plugins, DUTC Theme, Settings turns the extras on or off: stars, domains and players on server cards (each
only while the add-on or plugin it uses is enabled), console graphs while a server is off, and notification links
that open in a new tab.

## Install
Admin, Plugins, Import, pick `dutc-theme.zip`, then Install. The panel builds the theme's CSS (needs Node.js and yarn
on the panel host; the Docker image has them). Then choose it in Admin, Settings, Default theme. On Docker, a new panel
image comes without the built CSS; the theme rebuilds it on the queue worker after the next page view.

## Works with
Pelican 1.0.0-rc.4 or a later 1.x. Works on its own. With DUTC Servers installed the cards show favourite stars.
