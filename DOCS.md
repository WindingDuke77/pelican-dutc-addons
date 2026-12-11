# DUTC Servers guide

DUTC Servers adds server pages and tools to Pelican: Server Details, Change version, favourite servers, a Kill button
that is always there, boxes on the backup and subuser lists, Reduced logging, crash alerts, server notes, console
buttons, schedule templates, idle shutdown, Server Splitter and Backup Explorer.

Needs Pelican 1.0.0-rc.4 or a later 1.x. It works on its own and with any theme. Some extras use other add-ons:

- DUTC Theme draws the favourite stars, on its server cards and in its sidebar.
- DUTC Network gives Server Details a domain as the address, and a "Primary domain" button.
- The Player Counter plugin gives Server Details the hostname, map and players.
- DUTC Admin's Egg Switching adds its egg groups to Change version.
- DUTC Status keeps crash alerts quiet while it shows a server in maintenance.

## Install, update and uninstall

Go to Admin, Plugins, Import, pick `dutc-servers.zip`, then press Install. To update, import the newer zip.

Uninstalling drops the add-on's tables: favourites, the record of split servers, the Game names of backups, the
Reduced logging choices, the servers with crash alerts turned off, server notes, console buttons and idle shutdown
choices. Schedules made from a template are Pelican's own and stay. Servers that were split stay as ordinary servers, but deleting one no longer gives its share
back. Delete them first if you want the memory, disk and CPU returned.

## Settings

Open Admin, Plugins, DUTC Servers, Settings. A part that is off is not shown, and Pelican's own pages work as usual.
Saving shows "Settings saved".

| Setting | .env name | Default | What it does |
|---|---|---|---|
| Favourite servers, listed first | `DUTC_SERVERS_FAVOURITES` | On | Stars, and favourites first in the server list. |
| Kill button always on the console | `DUTC_SERVERS_KILL` | On | Adds Kill to the console page. |
| Server Details page | `DUTC_SERVERS_DETAILS` | On | Shows the Server Details page. |
| Change version | `DUTC_SERVERS_VERSION_SWITCH` | On | Shows the Change version button. |
| Backup first on Change version | `DUTC_SERVERS_BACKUP_FIRST` | On | Offers to back up the server before the version changes. See Backup first. |
| Backup and subuser extras | `DUTC_SERVERS_LIST_EXTRAS` | On | The boxes, the Game, 2FA and Last active columns, the audit log by day. |
| Reduced logging per subuser | `DUTC_SERVERS_REDUCED_LOGGING` | On | Shows the Reduced logging switch on the subuser list. |
| Backup Explorer | `DUTC_SERVERS_BACKUP_EXPLORER` | On | Lets users browse and restore from backups. |
| Crash alerts | `DUTC_SERVERS_CRASH_ALERTS` | On | Tells a server's owner when it stops on its own. See Crash alerts. |
| Users pick the server list tab that opens first | `DUTC_SERVERS_LIST_TAB` | On | A choice on each user's profile, under Customization. See Server list tab. |
| Server notes | `DUTC_SERVERS_NOTES` | On | A notes box on Server Details. See Server notes. |
| Saved console commands | `DUTC_SERVERS_CONSOLE_BUTTONS` | On | Buttons above the console that send a saved command. See Console buttons. |
| Schedule templates | `DUTC_SERVERS_SCHEDULE_TEMPLATES` | On | "From a template" on the Schedules page. See Schedule templates. |
| Idle shutdown | `DUTC_SERVERS_IDLE_SHUTDOWN` | On | Owners can have a server stop when nobody is on. See Idle shutdown. |
| Server Splitter | `DUTC_SPLITTER_ENABLED` | Off | Turns splitting on. Same switch as "Allow splitting" below. |
| Backup Explorer: most files a backup may list | `DUTC_EXPLORER_MAX_ENTRIES` | 100000 | From 1000 to 1000000. Bigger backups are not listed. |
| Primary domain as the address on Server Details | `DUTC_SERVERS_DOMAINS` | On | Needs DUTC Network enabled. |
| Hostname, map and players on Server Details | `DUTC_SERVERS_PLAYERS` | On | Needs the Player Counter plugin enabled. |
| Egg switching groups in Change version | `DUTC_SERVERS_SWITCH_GROUPS` | On | Needs DUTC Admin enabled. |
| No crash alerts while DUTC Status shows maintenance | `DUTC_SERVERS_STATUS_MAINTENANCE` | On | Needs DUTC Status enabled. |

The limits for splitting are set in Admin, Server Splitter:

| Setting | .env name | Default | What it does |
|---|---|---|---|
| Allow splitting | `DUTC_SPLITTER_ENABLED` | Off | Turns Server Splitter on for server pages. |
| Games a split server may use | `DUTC_SPLITTER_EGGS` | All eggs | The eggs offered for a new split server. |
| Least memory per server (MiB) | `DUTC_SPLITTER_MIN_MEMORY` | 512 | Both servers keep at least this much memory. |
| Least disk per server (MiB) | `DUTC_SPLITTER_MIN_DISK` | 1024 | Both servers keep at least this much disk. |
| Least CPU per server (%) | `DUTC_SPLITTER_MIN_CPU` | 50 | Both servers keep at least this much. 100% is one core. |
| Most split servers per server | `DUTC_SPLITTER_MAX_CHILDREN` | 3 | From 1 to 100. |

## Permissions

Admin role permissions are given in Admin, Roles. Root Admins can do everything. The two `splitter` ones are subuser
permissions, on the server's subuser form under "Server Splitter". Owners and admins always have them.

| Permission | Kind | What it allows |
|---|---|---|
| `view settings` | Admin role | Open Admin, Server Splitter. |
| `update settings` | Admin role | Save Admin, Server Splitter. |
| `update server` | Admin role | Admin-level Change version, on nodes the role may manage (see Change version). |
| `splitter.create` | Subuser | Open the Server Splitter page and use "Split server". |
| `splitter.delete` | Subuser | Open the Server Splitter page and delete servers split from this one. |

Pelican's own subuser permissions that the pages and buttons check:

| Page or button | Subuser permission needed |
|---|---|
| Server Details page | None beyond access to the server |
| Crash alerts switch on Server Details | Only the server's owner sees it |
| "Update Server Name" | `settings.rename` |
| Version line on Server Details | `startup.read` |
| Change version | `startup.update` and `settings.reinstall` |
| Kill | `control.stop` |
| Read server notes | None beyond access to the server |
| Change server notes | Only the server's owner and admins |
| Use and manage console buttons | `control.console` |
| "From a template" on Schedules | `schedule.create`, plus `control.restart` for the restart ones and `backup.create` for the backup one |
| Idle shutdown on Server Details | Only the server's owner sees it |
| Boxes above the backup list | `backup.read` |
| Boxes above the subuser list | `user.read` |
| Reduced logging switch | `user.update` |
| Explore and the Backup Explorer page | `backup.read` and `file.read` |
| Restore in Backup Explorer | `backup.restore` |

## Server Details

Open a server and pick Server Details in the menu. Anyone with access to the server can open it. It shows:

- Server Name, with "Update Server Name" to rename it. This is the name in the panel, not the game's own server name.
- Server Limits: CPU, Memory, Disk, Backups, Databases and Ports.
- Server Info: Hostname, Version, Map, Players, Uptime, Address, Node and ID. A value that is not known shows as "--".
- Usage: CPU, Memory, Disk and Status. The page refreshes every 15 seconds.
- CPU Usage and Memory Usage graphs, with a 1m or 5m view. They take one sample every 5 seconds.
- With DUTC Network, Address is the primary domain and a "Primary domain" button picks which one. Without it,
  Address is the IP and port.

## Crash alerts

When a server stops or restarts without anybody stopping it, its owner gets a panel notification (the bell) and an email, each
with a link to the console. The panel checks every node once a minute, so it needs Pelican's scheduler running, and
the email needs Pelican's queue worker and mail settings, as Pelican's own emails do.

A stop counts as "on its own" when all of these are true:

- the server was running at the last check and is now stopped, or it is running again but has restarted since
  (Wings restarts a crashed server by itself, often within seconds);
- nobody pressed Start, Stop, Restart or Kill, no schedule did, and nobody typed a console command, in the 3 minutes
  before the stop was seen (a `stop` typed in the console is not a crash);
- the server is not suspended, installing, restoring a backup or moving, and its node is not under maintenance;
- its node answered both checks.

The alert comes about two minutes after the stop, because the node reports console use up to a minute late. A server
gets at most one alert every 30 minutes.

The owner can turn alerts off for one server: open Server Details and untick "Tell me when this server stops on its
own" under Crash alerts. Subusers do not get alerts and do not see the switch. An admin turns alerts off for every
server with the Crash alerts setting.

With DUTC Status enabled, a server it shows as in maintenance gets no alert, as long as "No crash alerts while DUTC
Status shows maintenance" is on. Without DUTC Status, alerts work as above.

## Server notes

Server Details has a Notes box for anything worth knowing about the server: who runs it, what was changed, what not
to touch. It is plain text, up to 5000 characters.

1. Open Server Details.
2. Type in the Notes box.
3. Press Save. You see "Notes saved".

Everyone with access to the server can read the notes. Only the owner and admins can change them. Under the box it
says who last changed them and when.

## Console buttons

Buttons above the console send a saved command, as if it was typed. Each is written to the audit log like a typed
command. A server has up to 12.

1. Open the console and press "Console buttons".
2. Press "Add a button", then fill in Label and Command, for example "Save world" and `save-all`. Tick "Ask first"
   for a command that needs a second look, such as `stop`.
3. Press Save. You see "Console buttons saved".

To change or remove a button, open "Console buttons" again, change it or press its delete button, then Save. A server
with no buttons yet starts with a few for its game: Minecraft gets `save-all`, `list` and `whitelist reload`, Rust
gets `server.save` and `status`, and Source games get `status`. Remove the ones you do not want before you save.

Pressing a button sends the command at once, or after "Send" for an "Ask first" button. It only works while the server
is running. Anyone with Pelican's `control.console` permission can use and manage the buttons.

## Schedule templates

Pelican's Schedules page gets "From a template". It makes a normal schedule with its task, so you can edit it
afterwards like any schedule.

1. Open Schedules and press "From a template".
2. Pick a Template. For the daily ones, pick a Time (in your timezone).
3. Press "Make schedule".

| Template | What it makes |
|---|---|
| Restart every day at a time you pick | A restart at that time each day. It only runs while the server is online. |
| Backup every night, keep the newest N | A backup at that time each night. N is the server's backup limit: when all slots are used, Pelican deletes the oldest backup that is not locked. Not offered when the server has no backup slots. |
| Restart every 12 hours | A restart at midnight and midday. It only runs while the server is online. |

It needs Pelican's `schedule.create` permission, and the permission for the task: `control.restart` or
`backup.create`. Nothing is sent to the console before a restart.

## Idle shutdown

An owner can have a server stop when nobody has been on for a while, so it does not use the node for nothing.

1. Open Server Details.
2. Under Idle shutdown, tick "Stop when empty for" and type the minutes, from 10 to 240.
3. Press Save.

Once a minute the panel asks each running server with this on how many players are on. It asks the game itself, on
the server's main address and port, so no other plugin is needed:

- Minecraft Java servers (Vanilla, Paper, Purpur, Spigot, Fabric, Forge, NeoForge and the like) by Server List Ping.
- Source games (Garry's Mod, Counter-Strike, Team Fortress 2 and the like) and Rust by A2S. When the server has a
  `QUERY_PORT` startup setting, that port is asked instead.

When the answer has been 0 for the chosen minutes in a row, the server is stopped, as with the Stop button. The audit
log shows "Stopped the server" with the reason "idle shutdown", and the owner gets a panel notification. A query that
gets no answer is not taken as empty, so a server that does not answer is never stopped. Bots do not count as players.

The switch is only shown to the server's owner, and only for the games above. It needs Pelican's scheduler running.

## Change version

The button is on Server Details and on Pelican's Startup page. It shows when the server's egg has a version setting
(MC_VERSION, MINECRAFT_VERSION, VANILLA_VERSION, VERSION or SERVER_VERSION) or there is another edition to move to.

1. Stop the server.
2. Press "Change version".
3. Pick an Edition and type a Version, for example 1.21.4 or latest. Leave Version empty to leave it as it is.
4. Leave "Make a backup first" ticked if you want a backup. See Backup first.
5. Press "Reinstall with this version".

The server is reinstalled. Worlds and config files stay, but mods and plugins may not work on another edition or
version. The change is written to the audit log. The editions offered depend on who asks:

- Admins on a Minecraft server get Vanilla Minecraft, Paper, Purpur, Spigot, Folia, Fabric, Quilt, Forge Minecraft
  and NeoForge, where those eggs exist, plus any DUTC Admin switch group that holds the server's egg.
- Everyone else gets the switch groups that hold the server's egg, and only while DUTC Admin's Egg Switching is on.

## Backup first

Change version shows a "Make a backup first" box. When it is ticked, the panel starts a backup with Pelican's own
backup service, named "Before version change", then changes the version.

- The box is ticked when the server has a free backup slot.
- With every slot in use, the box cannot be ticked and says why. Delete an old backup to make room.
- The box is not shown when the server has no backup slots, or the user lacks the `backup.create` permission.
- If the backup does not start, nothing is changed and the reason is shown. Pelican's limits apply, such as its limit on
  backups made in a short time.
- The backup counts as one of the server's backups and is in the audit log, as one made on the Backups page.
- The change waits for the backup to finish, so nothing is changed while Wings is still saving files. The panel
  waits up to 20 seconds. If the backup takes longer, nothing is changed yet: click Change version again once the
  backup shows as finished on the Backups page. A finished backup from the last 30 minutes is used, so a second
  backup is not made.
- If the backup fails, nothing is changed.
- Turn it off with "Backup first on Change version" in Settings. The box is then not shown.

## Favourite servers

Each user has their own favourites. The star is on the DUTC Theme's server cards and in its server sidebar. Click the
star beside a server's name to add it ("Add to favourites"). The server list reloads with your favourites first, then
the other servers. Click the star again to remove it ("Remove from favourites").

## Server list tab

When a user can see servers they do not own, Pelican's server list has three tabs: My Servers, Others' Servers and All
Servers, and it always opens on My Servers. With this setting on, each user picks the tab that opens first on their
profile: Customization, Dashboard, "Server list opens on". It is saved as soon as they click, without Save changes.

- A link with `?tab=` in it still opens that tab.
- If the chosen tab is not there (the user no longer sees anyone else's servers), the list opens as usual.
- Picking My Servers removes the user's choice. Deleting a user removes it too.

## Kill

Pelican shows its own Kill only while a server is stopping. This add-on keeps a Kill button on the console page the
rest of the time. It can be pressed while the server is running, and it asks you to confirm first.

## Boxes and columns on backups and subusers

- Backups: "Backup storage" (space used by finished backups) and "Total backups" (how many, out of the limit).
  The size column is labelled "Compressed size". A "Game" column shows the egg the server ran when the backup was
  made. Backups made before the add-on was installed show "Unknown".
- Subusers: "Subusers", "Without 2FA" and "Recent changes" (the last five subuser changes). The list gains "2FA"
  and "Last active" columns.
- The audit log is grouped by day, newest first.

## Reduced logging

Open the server's subuser list and turn on "Reduced logging" for a subuser. From then on their file reads, file
downloads and console commands are still logged, but without which file or which command. Earlier entries are not
changed. Turn the switch off to log details again. A subuser cannot change their own switch.

## Server Splitter

A split moves part of a server's memory, disk and CPU into a new server on the same node, for the same owner.
Deleting the new server gives its share back.

An admin sets it up in Admin, Server Splitter: turn on "Allow splitting", pick the games a split server may use (or
leave it empty for all eggs), set the least memory, disk and CPU and the most split servers per server, then press
Save.

Owners, and subusers with a `splitter` permission, then find Server Splitter in the server's menu:

1. Press "Split server".
2. Fill in Name and Game, then "Memory to move (MiB)", "Disk to move (MiB)" and "CPU to move (%)".
3. Press Split. You see "Created" with the new name. The new server installs and appears in your server list.

The new server gets its own port: one of this server's extra ports if it has one, otherwise a free port on the node.
If it took one of this server's extra ports, restart this server to free the port. A subuser who splits a server gets
the same permissions on the new one. To remove a split server, press Delete on its row, then "Delete it". The server,
its files and its backups are deleted for good, and its memory, disk and CPU go back. The share also goes back when
an admin deletes the server elsewhere. Splits and deletions are written to the audit log.

A split server cannot be split again. Split the original server instead.

## Backup Explorer

Backups are read and restored on Pelican's queue worker. If "Reading the backup" never ends, check it is running.

1. Open the server's backup list and press "Explore" on a finished backup.
2. Wait while the page shows "Reading the backup". Big backups can take a few minutes. The page updates by itself.
3. Click folders to open them. Each row shows Name, Size and Modified.
4. Press "Restore" on a file or folder.
5. Choose "Where it was" or "Another folder", and type the folder, for example `restored/world`. Tick "Replace it if
   something with the same name is already there" if you want to overwrite. Press Restore.

You get a notification when the restore is done, or one that says it failed. Files are written to a hidden folder
first and moved into place at the end, so a failed restore leaves the live files as they were. Each restore is written
to the audit log. A backup's listing is kept for a week, so opening it again is quick. Deleting the backup clears it.

## Troubleshooting

| Message | What to do |
|---|---|
| "Set by the server environment, so not changed here" | Those values are set outside `.env`, for example in Docker. Change them there. |
| "The panel cannot write its .env file" (Server Splitter) | Set the `DUTC_SPLITTER_` values in the server environment. |
| "Stop the server first" | Change version only works while the server is offline. |
| "The node did not answer" (Change version) | Check the node is online, then try again. |
| "The version was not changed" | Saving the new edition or version failed, so nothing changed. Try again. |
| "The version was changed, but the reinstall did not start" | The node refused the reinstall. Check the node, then reinstall from Settings to download the new version. |
| "The admin has locked the version for this game." | Only an admin can change the version on this egg. |
| "This game does not accept ... as a version." | Type a version the egg allows. |
| "Fill in these startup settings first" | Fill in the named startup settings, then try again. |
| "Server splitting is turned off." | An admin turns it on in Admin, Server Splitter. |
| "This server has unlimited memory or disk" | An admin gives the server limits first. |
| "This server already has the most split servers allowed" | Delete a split server, or an admin raises the limit. |
| "This server was split from another server, so it cannot be split again." | Split the original server instead. |
| "There is no free port for the new server." | An admin adds ports to the node. |
| "The node could not create the new server." | Nothing was taken. Check the node and try again. |
| "... was not deleted", "Could not check the server files" | The node did not answer. Try again later. |
| "Backups kept in this storage cannot be explored" | Only backups stored on the node or in S3 can be explored. |
| "This backup has more than ... files and folders" | An admin raises "Backup Explorer: most files a backup may list". |
| "This backup could not be read" | Reload the page in a minute to try again. The backup may be damaged. |
| "... is already in /folder" | Tick "Replace", or pick another folder. |
| "That folder name is not allowed" | Use a folder inside the server files, without "..". |
| "The server is not running" (console buttons) | Start the server, then press the button again. |
| "The command was not sent" | The node did not take it. Check the server is running, then try again. |
| "Notes can be up to 5000 characters." | Shorten the notes, then press Save. |
| "Pick from 10 to 240 minutes." | Type a number of minutes in that range. |

## Known limits

- A new split server starts with no backups, databases or extra ports allowed. An admin raises them.
- Unlimited memory or disk cannot be split. Unlimited CPU is shared, so the new server gets unlimited CPU too.
- A server that is installing, suspended, restoring a backup or moving cannot be split, and a split is refused when
  the server already uses more disk than it would keep.
- A split server cannot be split again, so its share always goes back to the server it came from.
- Backup Explorer leaves links and device files out of the listing, and a read or restore may take up to an hour.
- Restored files get new permissions and dates.
- A server that restarts itself without a crash, for example a plugin that restarts it every night, also gets an
  alert, unless the restart was done with the panel's Restart button or a schedule.
- A crash within 3 minutes of a console command or a power button press is taken as a stop by hand, so no alert.
- Idle shutdown only knows Minecraft Java, Source games and Rust. Bedrock, proxies such as Velocity, and games that
  answer queries on a port other than the main one or `QUERY_PORT` are not stopped.
- Idle shutdown counts players as the game reports them. A server that hides its player count, or reports a fixed
  number, is never seen as empty.
- "Backup every night" keeps as many backups as the server's backup limit, not fewer. Locked backups are never deleted,
  so a server whose slots are all locked makes no new nightly backup.
