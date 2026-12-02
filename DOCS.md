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
| `create dutc_mod` | Add a mod. |
| `update dutc_mod` | Edit a mod. |
| `delete dutc_mod` | Delete a mod. |

Server pages follow the server's own permissions. Each page except the Mod Library also shows only on servers whose
egg fits its rule in `config/dutc-games.php`. An egg fits when its name contains one of the listed names as whole
words (so "Rust" does not match "Trust"), or when it has one of the listed tags or features. Upper and lower case do
not matter. The tag and feature lists are empty by default. "Source games" below means the Garry's Mod names plus
Counter-Strike: Source, Counter Strike Source, Team Fortress 2, Half-Life 2 Deathmatch, Day of Defeat: Source and
Counter-Strike: Global Offensive.

| Page | Egg names that fit | To see the page | For its buttons |
|---|---|---|---|
| Mod Library | The mod's "Offered to" list | `file.read` | Install, Reinstall: `file.create`. Uninstall: `file.delete`. Plus what the script steps need. |
| Backdoor Scanner | Garrys Mod, Garry's Mod, GMod | `file.read-content` | Scan now: `file.read-content`. |
| Workshop | Garrys Mod, Garry's Mod, GMod | `file.read-content` | Write workshop.lua: `file.create` and `file.update`. Download to server: `file.create`. |
| FastDL | Source games | `file.read-content` | Sync now: `file.read-content`. |
| FiveM Version | FiveM, RedM, FXServer | `file.read` | Install, Install a build by name: `file.create` and `file.delete`. |
| Plugins | Rust | `file.read` | Install: `file.create`. Update: `file.create` and `file.update`. Remove: `file.delete`. |
| Mods | Hytale | `file.read` | The same as Plugins. |

## Mod Library

The admin builds a list of mods and plugins in Admin, Mods. Server users install and uninstall them from the Mod
Library page of their server with one click. The page shows in a server's menu when at least one mod is offered to
its egg.

### Add a mod (admin)

1. Go to Admin, Mods. It sits in the same menu group as Eggs.
2. Click New mod and fill in the fields below.
3. Save. Use Edit or Delete on a row to change or remove a mod later.

| Field | Needed | What to enter |
|---|---|---|
| Name | Yes | The name users see. Up to 191 characters. |
| Download address | Yes | Where the file comes from. Must start with `https://`. Up to 1024 characters. |
| Description | No | A short note shown under the name. |
| Save as | Yes | The file name on the server, for example `sodium-0.5.jar`. No ".." or leading slash. |
| Folder | Yes | The folder to save in, inside the server folder. Starts as `mods`. Use `mods` for Forge and Fabric, `plugins` for Paper and Spigot. No ".." or leading slash. |
| Offered to | No | The eggs whose servers get this mod. Leave empty for "Every egg". |
| Install script | No | Steps run after the download. See below. |
| Uninstall script | No | Steps run when a user clicks Uninstall. The file above is deleted afterwards. |

### Install script and Uninstall script

These are panel steps, not shell scripts. The panel cannot run a shell script inside a server. It does each step
itself through the node's file and console calls, so only the six steps below exist.

| Step | Takes | What it does | Server permission the user needs |
|---|---|---|---|
| `download` | An https address, then a path | Downloads the file to that path. Missing folders are made. | `file.create` |
| `unzip` | A path | Unpacks that archive into the folder it is in. | `file.archive` |
| `move` | A from path, then a to path | Moves or renames a file or folder. | `file.update` |
| `mkdir` | A path | Makes the folder, and any missing folders above it. | `file.create` |
| `delete` | A path | Deletes that file or folder. | `file.delete` |
| `command` | The rest of the line | Sends it to the server console as one command. | `control.console` |

- One step per line. Empty lines are skipped. Lines starting with `#` are notes.
- Paths start in the server folder. No "..", no leading slash and no backslashes.
- No spaces in paths or addresses, because values are split on spaces. A console command may have spaces.
- Download addresses must start with `https://`. A script can have at most 50 steps.
- Console commands are skipped while the server is not running. The result message says how many were skipped.
- A user sees Install or Uninstall only when they have every permission that script's steps need.
- The form checks both scripts when you save and names the line that is wrong, for example
  `Line 2: "run" is not a step. Use download, mkdir, unzip, move, delete, command.`

### What Install, Reinstall and Uninstall do

Install:

1. The panel checks the mod is offered to this server and that you have the permissions its install script needs.
2. It makes the folder if it is missing and downloads the file to Folder/Save as.
3. It records the mod as installed on this server, so Uninstall is offered from here on.
4. It runs the install script, one step at a time, in order.
5. You see "Installed" with the mod's name, and are told to restart the server to load it.

Reinstall is the same button on an installed mod. It downloads the file again and runs the install script again.

Uninstall:

1. You confirm the question "Uninstall (name) from this server?".
2. The panel runs the uninstall script first.
3. It then deletes the mod's own file from where it was saved at install time, if it is still there. A file that an
   install step already moved or unpacked away is left out without an error.
4. It forgets the install. You see "Uninstalled" with the mod's name, and are told to restart the server to unload it.

A failed step stops the script. The steps before it stay done and nothing is undone. After a failed install script
the file is still downloaded and the mod counts as installed, so Uninstall is offered. After a failed uninstall script
the mod's own file is not deleted and the mod still counts as installed.

### Worked examples

A mod pack that comes as a zip holding one folder called `coolpack`. Download address
`https://example.com/packs/coolpack.zip`, Save as `coolpack.zip`, Folder `mods`. Install script:

```
# unpack the pack, then remove the zip
unzip mods/coolpack.zip
delete mods/coolpack.zip
command say CoolPack is installed, restart to load it
```

Uninstall script, one line: `delete mods/coolpack`. The zip is already gone by then, which is fine. Users need
`file.create`, `file.archive`, `file.delete` and `control.console` to install it, and `file.delete` to uninstall it.

A plugin that needs a settings file. Download address `https://example.com/files/exampleplugin-1.2.jar`, Save as
`ExamplePlugin.jar`, Folder `plugins`. Install script:

```
mkdir plugins/ExamplePlugin
download https://example.com/files/config.yml plugins/ExamplePlugin/config.yml
```

Uninstall script, one line: `delete plugins/ExamplePlugin`. The jar itself is deleted for you afterwards.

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
2. Leave "Keep the addons already in the file" on to add to the list. Turn it off to replace the list.
3. Confirm. Collections are replaced by the addons in them. The file is written from scratch, so comments are lost.

Download to server takes the same links or IDs. Items Steam offers as a plain file are saved in `garrysmod/addons`.
The message afterwards lists the items that need SteamCMD. Add those to the Workshop collection on the Startup page
instead. The Server download column shows "Plain file" or "Needs SteamCMD" for each addon.

## FiveM Version

1. Stop the server, then open FiveM Version. Each build shows its channel: Recommended, Latest, Optional, Critical
   or Older build.
2. Click Install on a build and confirm. The download can take a minute or two.
3. Start the server to use the new build.

For a build that is not listed, click Install a build by name. Enter the build's folder name (number, dash, 40 letters
and digits) or the full link to its `fx.tar.xz`. Only the `alpine` folder is replaced. Resources, `server.cfg` and
`txData` stay as they are. Reinstalling the server goes back to the version set on the Startup page.

## Plugins (Rust) and Mods (Hytale)

Both pages have an Installed tab and a browse tab, with Install, Update and Remove on each row. Remove deletes the
file only. Its settings and data files stay.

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

## Troubleshooting

| Message | What to do |
|---|---|
| A page is missing from the server menu | Check the tool is on in Settings, the egg name fits, and the user has the permission to see it. FastDL also needs the bucket, Mods (Hytale) a key, and the Mod Library at least one mod offered to that egg. |
| "This mod is set up wrongly; ask the admin to check it" | Open the mod in Admin, Mods and save it again. The form names the field or script line that is wrong. |
| "You may not install" or "You may not uninstall" | The script steps need permissions the user lacks. See the steps table. |
| "Could not install", "The download failed" | Check the mod's Download address opens and starts with `https://`. |
| "was downloaded, but its install steps did not finish" or "Could not uninstall" | The message names the failed step, or says the node did not answer. Fix the script, then use Reinstall or Uninstall again. |
| "console command was skipped because the server is not running" | Start the server, then use Reinstall or send the command by hand. |
| "Stop the server first." | FiveM builds install only while the server is stopped. |
| "A scan is already running." or "A sync is already running." | Wait for it. A run that has not finished after an hour no longer blocks a new one. |
| "The scan stopped at the file limit" | The scan checks up to 20,000 files by default (`max_files` in `config/dutc-games.php`). |
| "Could not unpack that old Workshop file (the panel needs the xz tool)" | Install `xz` on the panel host. |
| "The panel has no CurseForge API key. Ask the admin to add one." | Put your own key in Settings, API key. |
| "The author only allows downloads from the CurseForge website" | Download the mod from the link in the message and upload it by hand. |
| "No game folder found" | FastDL found none of `garrysmod`, `cstrike`, `tf`, `hl2mp`, `dod` or `csgo` in the server folder. |
| "The node did not answer" or "The site did not answer" | Try again in a minute. |

## Known limits

- Mod scripts are panel steps only: no shell, no quoting for spaces in paths and no undo for a failed script. A script
  runs while the page waits, and each call to the node waits up to 300 seconds, so many big downloads can time out.
- Uninstall uses the mod's current uninstall script. If you delete a mod, or stop offering it to an egg, it leaves the
  Mod Library on those servers and can no longer be uninstalled there. Its files stay on the server.
- The scanner reads text only, so well hidden code can fool it. By default it skips Lua files over 1024 KB and `.gma`
  packs over 64 MB, and keeps up to 1,000 findings (50 per file).
- Workshop: most items need SteamCMD. One request takes up to 1,000 items. Old packed `.gma` files over 64 MB cannot
  be unpacked on the panel.
- FiveM: Linux builds only. The longer list of builds is read from a web page, so it may shrink to the channel builds.
- FastDL: files go up as they are, not as `.bz2`. Files over 200 MB are left out by default.
