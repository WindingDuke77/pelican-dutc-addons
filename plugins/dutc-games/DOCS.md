# DUTC Games guide

DUTC Games adds game tools to each server: a Mod Library of mods the admin picks, a Garry's Mod Backdoor Scanner and
Workshop page, FiveM versions, Rust and Hytale plugin managers and FastDL. Needs Pelican 1.0.0-rc.4 or a later 1.x.
It works on its own, with any theme.

## Install, update and uninstall

1. Go to Admin, Plugins, Import.
2. Pick `dutc-games.zip`, then Install.

To update, import the newer zip the same way.

- Workshop downloads need the `xz` tool on the panel host. Docker images and most Linux installs have it.
- Backdoor scans and FastDL syncs run as background jobs on the panel's queue.
- If version 1.0.0 failed to install on MySQL or MariaDB, restart the queue worker first (`systemctl restart
  pelican-queue`, or restart the panel container), then import 1.0.1 or later.
- Uninstalling drops the add-on's own tables: the mod list from Admin, Mods, the record of which mods are installed
  where, and the last scan, sync and FiveM results. Files already on game servers are not touched.

## Settings

Open Admin, Plugins, DUTC Games, Settings. Values are saved to the panel's `.env` file. A page you turn on or off
shows or hides from the next page load.

| Setting | .env name | Default | What it does |
|---|---|---|---|
| Mod Library | `DUTC_GAMES_MOD_LIBRARY` | On | Shows Admin, Mods and the Mod Library page. |
| Backdoor Scanner (Garry's Mod) | `DUTC_GAMES_BACKDOOR_SCANNER` | On | Shows the Backdoor Scanner page. |
| Workshop (Garry's Mod) | `DUTC_GAMES_WORKSHOP` | On | Shows the Workshop page. |
| FastDL (Source games) | `DUTC_GAMES_FASTDL` | On | Shows the FastDL page, once the bucket is set. |
| FiveM Versions | `DUTC_GAMES_FIVEM` | On | Shows the FiveM Version page. |
| Rust Plugins (uMod) | `DUTC_GAMES_RUST` | On | Shows the Plugins page on Rust servers. |
| Hytale Mods (CurseForge) | `DUTC_GAMES_HYTALE` | On | Shows the Mods page on Hytale servers, once a key is set. |
| Public address | `DUTC_GAMES_FASTDL_URL` | Empty | Where players download from. No trailing slash. |
| S3 endpoint | `DUTC_GAMES_FASTDL_ENDPOINT` | Empty | The address of your S3 storage. |
| Bucket | `DUTC_GAMES_FASTDL_BUCKET` | Empty | The bucket to upload to. Empty turns FastDL uploads off. |
| Region | `DUTC_GAMES_FASTDL_REGION` | `auto` | The region your storage accepts. |
| Access key | `DUTC_GAMES_FASTDL_KEY` | Empty | Your own storage access key. |
| Secret key | `DUTC_GAMES_FASTDL_SECRET` | Empty | Your own storage secret key. |
| Path-style addresses | `DUTC_GAMES_FASTDL_PATH_STYLE` | Off | Needed by self-hosted storage such as MinIO, Garage or SeaweedFS, with a Region they accept. |
| API key | `DUTC_GAMES_CURSEFORGE_API_KEY` | Empty | Your own CurseForge API key, for Hytale Mods. |
| Backup first on mod installs and updates | `DUTC_GAMES_BACKUP_FIRST` | On | Offers to back up the server before a mod is installed or updated. See Backup first. |

- The FastDL bucket fields show only while FastDL is on. The API key field shows only while Hytale Mods is on.
- Access key, Secret key and API key are never shown again once saved. Leave a field empty to keep the saved value.
- With no API key here, the Modpack Manager plugin's key (`MODPACK_MANAGER_CURSEFORGE_API_KEY`) is used if it has one.
- A value set by the server environment (Docker, for example) cannot be changed here. Saving then says "Set by the
  server environment, so not changed here" and names the values. Change those where the environment is set.

## Permissions and which servers get each page

Admin, Mods uses these role permissions. Give them to a role in Admin, Roles.

| Permission | What it allows |
|---|---|
| `viewList dutc_mod` | See the list in Admin, Mods. |
| `view dutc_mod` | View a mod. |
| `create dutc_mod` | Add a mod. Also needs `update egg`. |
| `update dutc_mod` | Edit a mod. Also needs `update egg`. |
| `delete dutc_mod` | Delete a mod. |

Server pages follow the server's own permissions. Each page except the Mod Library also shows only on servers whose
egg fits its rule in `config/dutc-games.php`. An egg fits when its name contains one of the listed names as whole
words (so "Rust" does not match "Trust"), or when it has one of the listed tags or features. Upper and lower case do
not matter. The tag and feature lists are empty by default. "Source games" below means the Garry's Mod names plus
Counter-Strike: Source, Counter Strike Source, Team Fortress 2, Half-Life 2 Deathmatch, Day of Defeat: Source and
Counter-Strike: Global Offensive.

| Page | Egg names that fit | To see the page | For its buttons |
|---|---|---|---|
| Mod Library | The mod's "Offered to" list | `file.read` | Install, Reinstall, Update, Uninstall: `file.create`, `file.update` and `file.delete`. |
| Backdoor Scanner | Garrys Mod, Garry's Mod, GMod | `file.read-content` | Scan now: `file.read-content`. |
| Workshop | Garrys Mod, Garry's Mod, GMod | `file.read-content` | Write workshop.lua: `file.create` and `file.update`. Download to server: `file.create`. |
| FastDL | Source games | `file.read-content` | Sync now: `file.read-content`. |
| FiveM Version | FiveM, RedM, FXServer | `file.read` | Install, Install a build by name: `file.create` and `file.delete`. |
| Plugins | Rust | `file.read` | Install: `file.create`. Update and Update all: `file.create` and `file.update`. Remove: `file.delete`. |
| Mods | Hytale | `file.read` | The same as Plugins. |

## Mod Library

The admin builds a list of mods and plugins in Admin, Mods. Server users install and uninstall them from the Mod
Library page of their server with one click. The page shows in a server's menu when at least one mod is offered to
its egg.

### Add a mod (admin)

You need the `create dutc_mod` (or `update dutc_mod`) permission and also `update egg`, because a mod's script runs on
your nodes in the same way as an egg's install script.

1. Go to Admin, Mods. It sits in the same menu group as Eggs.
2. Click New mod and enter a name.
3. Pick a preset, or write your own scripts.
4. In the install script, replace `PASTE-ADDRESS-HERE` with the real download address. Change the folder and file name.
5. Make the same changes in the uninstall script box below it.
6. Save.

| Field | Needed | What to enter |
|---|---|---|
| Name | Yes | The name users see. Up to 191 characters. |
| Offered to | No | The eggs whose servers get this mod. Leave empty for "Every egg". |
| Description | No | A short note shown under the name. |
| Preset | No | Fills in both scripts, replacing what is there. |
| Install script | Yes | Bash, run when a user clicks Install or Reinstall. |
| Uninstall script | No | Bash, run when a user clicks Uninstall. Without one the Uninstall button is not shown. |

The presets are: Minecraft plugin, Minecraft mod, Minecraft datapack, Minecraft mods from a zip, Rust plugin, Garry's
Mod addon from a zip, SourceMod plugin, BepInEx plugin, FiveM resource from git, and an empty script.

### How the scripts run

- They are real bash scripts. They run in a separate container on the node, as root, like an egg's install script.
- The server must be stopped. While a script runs, the server shows as installing and cannot be started.
- The server's files are in `/mnt/server`. The server's startup variables can be read as `$NAME`.
- `bash`, `curl`, `wget`, `unzip`, `tar`, `git` and `jq` are there. The container image is set in
  `config/dutc-games.php`, under `mod_library`.
- `set -e` stops the script at the first command that fails. A script that ends with an error counts as failed.
- A script that still has `PASTE-ADDRESS-HERE` in it cannot be saved or run.
- A script can change or delete any file of that server. Only add scripts you trust, and test them on a spare server.

### What Install, Reinstall and Uninstall do

A user needs `file.create`, `file.update` and `file.delete` on the server to see the buttons.

1. You confirm. The panel checks that the server is stopped and not busy.
2. The script runs. You are taken to the console, which shows it as it runs.
3. You get a notification that says if it worked.
4. Start the server to use the change.

Reinstall runs the install script again. When an admin edits a mod after it was installed on a server, that
server's Mod Library shows "Script updated" on the mod, and Update in place of Reinstall. Update runs the install
script again in the same way. The badge goes once the script has run without an error. Any edit to the mod counts,
not only a change to its script. If an install script fails, what it already did stays, the server is not
locked, and Uninstall is offered. If an uninstall script fails, the mod still counts as installed.

The game itself is not reinstalled.

### Example

Install script:

```bash
#!/bin/bash
set -euo pipefail
cd /mnt/server

URL="https://example.com/files/ExamplePlugin.jar"
FOLDER="plugins"
FILE="ExamplePlugin.jar"

mkdir -p "$FOLDER"
curl -fsSL -o "$FOLDER/$FILE" "$URL"
```

Uninstall script:

```bash
#!/bin/bash
set -euo pipefail
cd /mnt/server

rm -f "plugins/ExamplePlugin.jar"
```

### Updating from an older version

Mods made in 1.0.4 or 1.0.5 are changed for you: their download address becomes the same download in bash. The step
words of 1.0.5 (`download`, `unzip` and so on) are kept as notes in the script, and you write them again in bash.

## Backdoor Scanner (Garry's Mod)

Finds Lua code that looks like a backdoor. It only reads files and never changes them.

1. Open Backdoor Scanner and click Scan now. The scan runs in the background and the page updates when it is done.
2. Read the table: Risk (High, Medium or Low), File with its line, What it does, and Code.

It looks in `garrysmod/addons`, `garrysmod/lua`, `garrysmod/gamemodes` and `garrysmod/cache/srcds`, including the Lua
inside `.gma` packs. A finding is a place to look, not proof. Expect some false alarms from admin tools.

## Workshop (Garry's Mod)

The page lists the addons in `garrysmod/lua/autorun/server/workshop.lua`. Players download those when they join.

1. Click Write workshop.lua. In Collection or addons, enter a Workshop collection link or ID, or addon links or IDs,
   one per line or separated by commas.
2. Leave "Keep the addons already in the file" on to add to the list. Turn it off to replace the list. If the file is
   over 512 KB or cannot be read, Keep stops with a message and nothing is written.
3. Confirm. Collections are replaced by the addons in them. The file is written from scratch, so comments are lost.

Download to server takes the same links or IDs. Items Steam offers as a plain file are saved in `garrysmod/addons`.
The message afterwards lists the items that need SteamCMD. Add those to the Workshop collection on the Startup page
instead. The Server download column shows "Plain file" or "Needs SteamCMD" for each addon.

## FiveM Version

1. Stop the server, then open FiveM Version. Each build shows its channel: Recommended, Latest, Optional, Critical
   or Older build.
2. Click Install on a build and confirm. The download can take a minute or two.
3. Start the server to use the new build.

For a build that is not listed, click Install a build by name. Enter the full link to its `fx.tar.xz` from Cfx.re, or an
older build's folder name (number, dash, 40 letters and digits). Only the `alpine` folder is replaced. Resources, `server.cfg` and
`txData` stay as they are. Reinstalling the server goes back to the version set on the Startup page.

## Plugins (Rust) and Mods (Hytale)

Both pages have an Installed tab and a browse tab, with Install, Update and Remove on each row. Remove deletes the
file only. Its settings and data files stay. When at least one row has an update, Update all on the Installed tab
updates them one after another. One that fails does not stop the rest, and one message at the end names those that
were updated and those that failed.

- Plugins: Browse uMod searches uMod. Plugins are saved in `carbon/plugins` when the server has a `carbon` folder,
  otherwise in `oxide/plugins`. Oxide and Carbon load new and changed plugins by themselves, so no restart is needed.
- Mods: the page shows once a CurseForge API key is set. Browse CurseForge searches CurseForge. Mods are saved in
  `Server/mods`. Restart the server to load new or updated mods. Update saves the new file and deletes the old one.
  Files someone added by hand are listed too. They can be removed here, but not updated.

## FastDL (Source games)

The page shows once Bucket is set and Public address is a web address. It copies `maps`, `materials`, `models`,
`sound`, `particles` and `resource` from the game folder to your bucket, in a folder named after the server's short id.

1. Open FastDL and click Sync now. The sync runs in the background.
2. Copy the line the page shows into `server.cfg`, for example `sv_downloadurl "https://fastdl.example.com/1a2b3c4d/"`.

Only new and changed files are sent. Files deleted on the server are deleted from the bucket. Anyone with the link can
download these files.

## Backup first

Before a mod is installed or updated, the panel can start a backup of the server with Pelican's own backup service.
It shows as a "Make a backup first" box:

- Mod Library: at the top of the page. It applies to Install, Reinstall and Update, not to Uninstall.
- Plugins (Rust) and Mods (Hytale): in the window that opens on Install, Update and Update all.
- Workshop: in the "Download to server" window.

The backup is named, for example, "Before mod install: (mod name)" or "Before mod update: (mod name)".

- The box is ticked when the server has a free backup slot.
- With every slot in use, the box cannot be ticked and says why. Delete an old backup to make room.
- The box is not shown when the server has no backup slots, or the user lacks the `backup.create` permission. Install
  and Update then work in one click, as before.
- If the backup does not start, the mod is not installed and the reason is shown. Pelican's limits apply, for
  example its limit on backups made in a short time.
- The backup counts as one of the server's backups and is in the audit log, as one made on the Backups page.
- The install waits for the backup to finish, so nothing is changed while Wings is still saving files. The panel
  waits up to 20 seconds. If the backup takes longer, nothing is installed yet: do the same again once the backup
  shows as finished on the Backups page. A finished backup with the same name from the last 30 minutes is used, so
  a second backup is not made.
- If the backup fails, the mod is not installed.
- Turn it off with "Backup first on mod installs and updates" in Settings. The box is then not shown.

## Troubleshooting

| Message | What to do |
|---|---|
| A page is missing from the server menu | Check the tool is on in Settings, the egg name fits, and the user has the permission to see it. FastDL also needs the bucket, Mods (Hytale) a key, and the Mod Library at least one mod offered to that egg. |
| "This mod is not set up fully" | Open the mod in Admin, Mods. The script is empty or still has `PASTE-ADDRESS-HERE` in it. |
| "Scripts are turned off for this server" | Set "Run Install Script?" for that server in Admin, Servers, so it is not on Skip. |
| "The server is busy or not available right now" | It is installing, suspended, moving or restoring. Wait, then try again. |
| "Installing (name) failed" or "Uninstalling (name) failed" | The script ended with an error. Read it with View Install Log on the server in Admin, Servers, or watch the console. |
| "Stop the server first." | Mod scripts and FiveM builds only run while the server is stopped. |
| "A scan is already running." or "A sync is already running." | Wait for it. A run that has not finished after an hour no longer blocks a new one. |
| "The scan stopped at the file limit" | The scan checks up to 20,000 files by default (`max_files` in `config/dutc-games.php`). |
| "Could not unpack that old Workshop file (the panel needs the xz tool)" | Install `xz` on the panel host. |
| "The panel has no CurseForge API key. Ask the admin to add one." | Put your own key in Settings, API key. |
| "The author only allows downloads from the CurseForge website" | Download the mod from the link in the message and upload it by hand. |
| "No game folder found" | FastDL found none of `garrysmod`, `cstrike`, `tf`, `hl2mp`, `dod` or `csgo` in the server folder. |
| "The node did not answer" or "The site did not answer" | Try again in a minute. A mod script may still have run, so check the server first. |

## Known limits

- A failed mod script is not undone. What it did before the error stays.
- The script boxes load their code colours from a public website (cdnjs), as Pelican's own editors do. When it cannot
  be reached you get plain text boxes.
- Uninstall uses the mod's current uninstall script. If you delete a mod, or stop offering it to an egg, it leaves the
  Mod Library on those servers and can no longer be uninstalled there. Its files stay on the server.
- The scanner reads text only, so well hidden code can fool it. By default it skips Lua files over 1024 KB and `.gma`
  packs over 64 MB, and keeps up to 1,000 findings (50 per file).
- Workshop installs are not tracked, so they get no update check. Download an item again to get its newest version.
- Workshop: most items need SteamCMD. One request takes up to 1,000 items. Old packed `.gma` files over 64 MB cannot
  be unpacked on the panel. The page reads at most 512 KB of `workshop.lua`: a larger file shows no addons, and Write
  workshop.lua with Keep on refuses to run rather than lose them.
- FiveM: Linux builds only. The longer list of builds is read from a web page, so it may shrink to the channel builds.
- FastDL: files go up as they are, not as `.bz2`. Files over 200 MB are left out by default.
