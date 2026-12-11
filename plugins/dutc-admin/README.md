# DUTC Admin

Admin tools for [Pelican](https://pelican.dev). Part of
[DUTC add-ons by WindingDuke77](https://github.com/WindingDuke77/pelican-dutc-addons). GPL-3.0, credit kept (see
`LICENSE` and `NOTICE.md`).

Full guide: [DOCS.md](DOCS.md).

## What it adds
- **Egg Catalog**: browse Pelican's public egg index by category and import an egg with one click.
- **Egg update notice**: a daily check of eggs in use against their source, with a list of what changed and an
  Update egg button that keeps servers' values.
- **Bulk power**: Start, Stop, Restart or Kill the ticked servers on Admin, Servers, with one summary when done.
- **Egg Variables**: find which eggs use a startup variable, and change its default or visibility on many at once.
- **Tags**: every tag on nodes, eggs and packages, renamed or removed everywhere at once.
- **Packages**: save a game, image and limits once, then create servers from it on the first node with room.
- **Clone** and **Create Package** buttons on the admin server page.
- **Egg Switching**: groups of eggs server owners may switch between (with DUTC Servers' Change version).
- **Redaction Rules**: patterns hidden from new audit log entries, such as passwords typed into the console.
- **Locations**: group nodes by where they are (uk, us-east).
- **Migrator**: bring users (with their passwords), nodes, ports, eggs and servers over from Pterodactyl 0.7 or 1.x or
  another Pelican panel. Run the export script on the old panel, upload the file, test the import, then import.
  Servers keep their ids, so a node's files are found again once its Wings points at this panel.

## Permissions
Root Admins can use everything. For other admin roles, set these in Admin, Roles: `dutc_package`,
`dutc_switch_group`, `dutc_redaction_rule`, `dutc_location`. The Egg Catalog needs Pelican's `import egg`, the egg update
notice `update egg`, bulk power `update server`, the Egg Switching on/off switch `update settings`, Create server
`create server`, and the Migrator `create user`, `create node` and `create server`.

## Settings
Admin, Plugins, DUTC Admin, Settings turns each page on or off (Egg Catalog, Egg Variables, Tags, Packages, Egg
Switching, Redaction Rules, Locations, Migrator, Clone and Create Package, Egg update notice, Bulk power) and sets how often the egg catalogue is
fetched. A page that is off does nothing: Redaction Rules off also stops redacting. Saved data is kept.

## Install
Admin, Plugins, Import, pick `dutc-admin.zip`, then Install.

## Works with
Pelican 1.0.0-rc.4 or a later 1.x. Works on its own.
