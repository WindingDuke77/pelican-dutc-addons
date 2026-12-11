# DUTC Games

Game tools for [Pelican](https://pelican.dev). Part of
[DUTC add-ons by WindingDuke77](https://github.com/WindingDuke77/pelican-dutc-addons). GPL-3.0, credit kept (see
`LICENSE` and `NOTICE.md`).

Each page shows only on servers whose egg fits (by name, tag or feature; see `config/dutc-games.php`).

Full guide: [DOCS.md](DOCS.md).

## What it adds
- **Mod Library**: admins add mods and plugins in Admin, Mods; owners install and uninstall them on a matching server
  in one click. Each mod has an install script and an uninstall script in bash, with presets to start from.
- **Backdoor Scanner** (Garry's Mod): reads the server's Lua files, including inside `.gma` packs, and lists suspicious
  code with file, line and why. It never changes files. Expect some false alarms from admin tools.
- **Workshop** (Garry's Mod): writes `workshop.lua` from a collection or addon links, and downloads items Steam serves
  directly into `garrysmod/addons` (unpacked so the game can load them). Items that need SteamCMD are listed.
- **FiveM Version**: pick the recommended, latest or a specific FXServer build and install it. The server must be
  stopped.
- **Rust Plugins**: search uMod, then install, update and remove plugins (Oxide or Carbon).
- **Hytale Mods**: browse CurseForge, then install, update and remove mods. Needs a CurseForge API key in the panel's
  `.env` as `DUTC_GAMES_CURSEFORGE_API_KEY` (the Modpack Manager plugin's key is used when that is not set).
- **Backup first**: a "Make a backup first" box on mod installs and updates starts a backup of the server first.
- **FastDL** (Source games): sync new and changed maps, models, materials and sounds to an S3-compatible bucket. Hidden
  until `DUTC_GAMES_FASTDL_BUCKET`, `_KEY`, `_SECRET`, `_ENDPOINT` and `_URL` are set in `.env`. Self-hosted stores
  such as MinIO, Garage or SeaweedFS also need `DUTC_GAMES_FASTDL_PATH_STYLE=true` and a `_REGION` they accept.

## Permissions
Admin, Mods uses the role permission `dutc_mod`; adding or editing a mod also needs `update egg`. Server pages follow the server's file permissions.

## Settings
Admin, Plugins, DUTC Games, Settings turns each tool on or off and holds the FastDL bucket and the CurseForge key.
Keys are never shown again once saved; leave them empty to keep them.

## Install
Admin, Plugins, Import, pick `dutc-games.zip`, then Install. Workshop downloads need `xz` on the panel host (Docker
images and most Linux installs have it).

If version 1.0.0 failed to install on MySQL or MariaDB, restart the queue worker first (`systemctl restart
pelican-queue`, or restart the panel container), then import 1.0.1: the running worker still holds the old migration.

## Works with
Pelican 1.0.0-rc.4 or a later 1.x, any theme. Works on its own.
