# DUTC Servers

Extra server pages for [Pelican](https://pelican.dev). Part of
[DUTC add-ons by WindingDuke77](https://github.com/WindingDuke77/pelican-dutc-addons). GPL-3.0, credit kept (see
`LICENSE` and `NOTICE.md`).

Full guide: [DOCS.md](DOCS.md).

## What it adds
- **Server Details**: rename in place, limits, live info (players with the Player Counter plugin), CPU and memory
  graphs with a 1 minute or 5 minute view.
- **Change version**: reinstall with another Minecraft edition or version, from Server Details or Server Options. With
  DUTC Admin's Egg Switching, owners can also move between the eggs in a group.
- **Backup first**: a "Make a backup first" box on Change version starts a backup before the reinstall.
- **Favourite servers**: a star on each server, favourites first in the list.
- **Server list tab**: each user picks whether My Servers, Others' Servers or All Servers opens first, under
  Customization on their profile.
- **Kill** always on the console, not only while a server is stopping.
- **Boxes** above the backup and subuser lists (storage used, subusers without 2FA, recent changes), 2FA and Last
  active columns on subusers, and the audit log grouped by day.
- **Backups**: a Game column (what the server ran when the backup was made) and the size labelled as compressed.
- **Reduced logging** per subuser: their file reads, downloads and console commands stay in the audit log without the
  details. Set by anyone who may edit the server's subusers.
- **Crash alerts**: a panel notification and an email to the owner when a server stops on its own. Owners can turn
  them off per server on Server Details.
- **Server notes** on Server Details: plain text that everyone on the server can read and the owner and admins can
  change, with who changed it last.
- **Console buttons**: up to 12 saved commands as buttons above the console, with "Ask first" for risky ones and
  starter buttons for Minecraft, Rust and Source games.
- **Schedule templates**: "From a template" on the Schedules page makes a daily restart, a nightly backup or a restart
  every 12 hours as a normal Pelican schedule.
- **Idle shutdown**: owners can have a Minecraft Java, Source or Rust server stop when nobody has been on for 10 to
  240 minutes. The add-on asks the game itself, so no other plugin is needed.
- **Server Splitter**: owners make a new server from part of a server's memory, disk and CPU; deleting it gives them
  back. Off until an admin turns it on in Admin, Server Splitter (allowed eggs, minimum sizes, how many per server).
- **Backup Explorer**: browse a backup's files and restore one file or folder to the live server. Works with Wings and
  S3 backups.

## Settings
Admin, Plugins, DUTC Servers, Settings turns each part on or off, including the extras that use other add-ons and
plugins (DUTC Network, Player Counter, DUTC Admin, DUTC Status), and sets the Backup Explorer's file limit.

## Install
Admin, Plugins, Import, pick `dutc-servers.zip`, then Install.

## Known limits
New split servers start with no backups, databases or extra ports allowed; an admin raises them. A parent with
unlimited CPU gives its children unlimited CPU. Restored files get new permissions and dates.

## Works with
Pelican 1.0.0-rc.4 or a later 1.x, any theme. Works on its own.
