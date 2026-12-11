# DUTC Admin guide

DUTC Admin adds admin tools to the Pelican panel: an egg catalogue, egg update notices, bulk edits for egg variables
and tags, bulk power for servers, game packages, server cloning, egg switching groups, audit log redaction, node
locations and a migrator from Pterodactyl or another Pelican panel.

Needs Pelican 1.0.0-rc.4 or a later 1.x. It works on its own. Egg Switching is used by the Change version feature of
DUTC Servers, and DUTC Metrics shows a table by location when DUTC Admin is installed.

## Install, update and uninstall

1. Go to Admin, Plugins and choose Import.
2. Pick `dutc-admin.zip`, then choose Install.

To update, import the newer zip the same way.

Uninstalling drops the add-on's own tables. This deletes your locations, packages, switch groups, redaction rules,
egg update results and the list of past imports. Servers, users, nodes and eggs made with the add-on are normal Pelican records and are not
in these tables.

## Settings

Go to Admin, Plugins, DUTC Admin, Settings. Values are saved to the panel's `.env` file. A part that is off is not
shown and does nothing. Its saved data is kept for when it is turned on again. A page that you turn on or off shows
from the next page load.

| Setting | .env name | Default | What it does |
| --- | --- | --- | --- |
| Egg Catalog | `DUTC_ADMIN_EGG_CATALOG` | On | Shows the Egg Catalog page. |
| Egg Variables | `DUTC_ADMIN_EGG_VARIABLES` | On | Shows the Egg Variables page. |
| Tags | `DUTC_ADMIN_TAGS` | On | Shows the Tags page. |
| Packages | `DUTC_ADMIN_PACKAGES` | On | Shows the Packages page. |
| Egg Switching | `DUTC_ADMIN_SWITCH_GROUPS` | On | Shows the Egg Switching page. |
| Redaction Rules | `DUTC_ADMIN_REDACTION` | On | Shows the page. Off also stops redacting new audit log entries. |
| Export to CSV on the Activity page | `DUTC_ADMIN_AUDIT_EXPORT` | On | Shows the Export to CSV button. |
| Locations | `DUTC_ADMIN_LOCATIONS` | On | Shows the Locations page. |
| Migrator | `DUTC_ADMIN_MIGRATOR` | On | Shows the Migrator page. |
| Clone and Create Package on the server page | `DUTC_ADMIN_SERVER_ACTIONS` | On | Shows the two buttons. |
| Egg update notice | `DUTC_ADMIN_EGG_UPDATES` | On | Checks eggs in use once a day and shows the notice. Off stops the check. |
| Bulk power on the server list | `DUTC_ADMIN_BULK_POWER` | On | Shows the Power buttons for ticked servers. |
| Server owners may switch eggs within a group | `DUTC_EGG_SWITCHING` | Off | Lets owners use switch groups. |
| Egg Catalog: fetch the list again after (minutes) | `DUTC_ADMIN_CATALOG_CACHE_MINUTES` | 360 | 5 to 10080. |

## Permissions

Root Admins can use everything. For other admin roles, set permissions in Admin, Roles.

The add-on adds four permission groups. Each has `viewList`, `view`, `create`, `update` and `delete`, for example
`create dutc_package`. The other pages use permissions that Pelican already has.

| Permission | What it allows |
| --- | --- |
| `dutc_package` | The Packages page. `create dutc_package` also allows the Create Package button. |
| `dutc_switch_group` | The Egg Switching page and its groups. |
| `dutc_redaction_rule` | The Redaction Rules page and its rules. |
| `dutc_location` | The Locations page and its locations. |
| `import egg` | The Egg Catalog page. |
| `update egg` | The Egg Variables page, and the egg update notice, Check for updates, See changes and Update egg. |
| `update server` | Bulk power on Admin, Servers. Only for servers on nodes the role may use. |
| `update node` and `update egg` | The Tags page. Both are needed. |
| `create server` | Create server on a package, and the Clone button. |
| `update settings` | The on and off button on the Egg Switching page. |
| Root Admin only | The Migrator page, because an import can make Root Admins and add eggs. |

## Egg Catalog

Find it at Admin, Egg Catalog, in the same menu group as Eggs. It lists the game and app eggs published by the Pelican
community.

1. Type in the search box, or pick a category from All categories.
2. Choose Import on an egg. You see "Imported" with the egg's name. The egg is now in Eggs, where you can edit it.
3. Choose Refresh to fetch the list again before the cache time is up.

An egg that is already in the panel shows an Installed badge and has no Import button.

## Egg update notice

Once a day the panel checks each egg that at least one server uses against its source. The source is the egg's own
update URL. An egg without one is matched by name with the Egg Catalog. An egg with neither is not checked.

The check compares the startup command, install script, config files, startup detection, stop command, Docker images
and variables. Spaces and line endings do not count.

Eggs that differ show in an Egg updates box on the dashboard and above Admin, Eggs:

- **Update available**: the source has changed. Choose See changes.
- **Could not check**: the source could not be fetched within 10 seconds, or could not be read. This does not mean
  there is no update. It is checked again the next day.

To check now, choose Check for updates on Admin, Eggs. The box fills in when the check is done. Reload the page.

1. Choose See changes on the egg, in the box or at the top of the egg's page.
2. Read the list: install script, startup command, variables added, removed or changed. A new variable that is
   required and has no default is in bold. Each server needs a value for it.
3. Choose Update egg. This runs Pelican's own egg updater. Servers keep the values they have set. A removed variable
   is removed from every server.

The egg keeps its uuid and update URL. It takes the source's name, description and tags.

## Egg Variables

Find it at Admin, Egg Variables, in the same menu group as Eggs. It lists every startup variable of every egg, with
its default, rules, tags and whether users can see or edit it. Filter by Egg or Variable, or search by env variable.

1. Use the Users see and Users edit switches on a row to change one variable.
2. To change many, tick the rows and choose a bulk action: Set default, Users see and edit, Users see, cannot edit, or
   Hidden from users.
3. For Set default, type the New default value. Leave it empty for no default.

Set default only changes a variable when that egg's own rules accept the value. The result says "Updated 3 of 5" and
names the ones that refused. New defaults apply to servers created after the change.

## Tags

Find it at Admin, Tags, in the same menu group as Nodes. It lists every tag in use, with how many nodes, eggs and
packages have it. You add tags on a node or an egg. A tag exists while something uses it.

1. Choose Rename on a tag, type the New name and confirm. It is renamed on every node, egg and package.
2. Choose Remove and confirm. It is removed everywhere. Packages that used it to pick nodes will pick from all nodes.

## Packages

Find it at Admin, Packages, in the same menu group as Eggs. A package saves a game, image and limits once.

1. Choose New package. Set the name, Game (egg), Docker image, CPU, Memory, Disk, Backups, Databases, Extra ports and
   Node tags. For CPU, Memory and Disk, 0 means unlimited. Leave Docker image empty to use the egg's first image.
2. Leave Node tags empty to allow any node. With tags set, only nodes with these tags are used.
3. To make a server, choose Create server on the package. Type the Server name and pick the Owner.

The panel picks a node with room that your role may use, takes its first free port and installs the server. You see
"Created" with the server name, "It is installing now." and an Open button. The server uses the egg's default startup
values.

## Clone and Create Package

Both buttons are on the admin server page.

- Clone needs `create server`. It makes a new server with the same game, image, startup settings and limits, on the
  first free port, trying the same node first. Type the Server name and pick the Owner, then choose Clone. Files,
  databases and backups are not copied.
- Create Package needs `create dutc_package`. It saves the server's game, image and limits as a package. Type the
  Package name and an optional description, then choose Create package. The new package has no node tags.

## Bulk power

Go to Admin, Servers and tick the servers. Choose Power, then Start, Stop, Restart or Kill.

1. The confirmation lists the server names, up to 20, then "and N more". Choose the button again to confirm.
2. The panel sends the signal in the background, 5 servers at a time. You see "Start is being sent".
3. When every server has had it, a notification says how many worked, for example "Start sent to 8 of 10 servers",
   and names the ones that failed or were skipped. Find it under the bell icon.

Suspended and installing servers are skipped, as are servers on nodes your role may not use. Each signal is in the
audit log under your name, as if you had pressed the button on the server.

## Egg Switching

Find it at Admin, Egg Switching, in the same menu group as Eggs. A switch group is a set of eggs. A server using any
egg in a group may switch to any other egg in that group. Owners do the switch with Change version in DUTC Servers.

1. Choose New group. Type a name, for example "Minecraft Java", and pick at least two eggs.
2. Choose Let users switch eggs and confirm. The page then says "Switching is on". This needs `update settings`.
3. To stop it, choose Turn switching off. Your groups are kept. Admins can always switch.

## Redaction Rules

Find it at Admin, Redaction Rules. A rule replaces matching text before an audit log entry is saved, for example a
password typed into the console.

1. Choose New rule and type a name.
2. Type the Pattern (regular expression). Example: `(?i)(?<=/login )\S+` hides what follows /login.
3. Set the replacement. The default is `[redacted]`. Leave enabled on and save.

Rules apply to every new audit log entry. Entries already saved are not changed.

- **Test a rule:** type a pattern and some sample text, then press Test to see what would be saved in the log. Turn
  on Use all enabled rules to run the sample through every enabled rule instead. Nothing is saved.
- **Restore basic rules:** adds back any basic rule that was deleted. Rules you have, edited or not, are left alone.

Installing or updating to 1.0.5 adds these basic rules. Edit, turn off or delete any of them. A rule you already have
with the same name is left alone.

| Rule | On | Hides |
| --- | --- | --- |
| Login and register commands | Yes | What follows `/login`, `/l`, `/register`, `/reg`, `/changepassword`, `/cp` and `/auth`. |
| Game server password commands | Yes | The value after `rcon_password`, `sv_password`, `rcon.password`, `server.password`, `sv_setsteamaccount` and `enablecheats`. |
| Password, token and key settings | Yes | The value in `password=`, `token:`, `api_key=` and similar, also in links. |
| Passwords in links | Yes | The password in `https://user:password@host`. |
| Discord webhook tokens | Yes | The token part of a Discord webhook link. |
| API tokens | Yes | GitHub, GitLab, Slack, Discord bot and CurseForge style tokens, and `sk-` keys. |
| Email addresses | No | Every email address. |
| IP addresses | No | Every IPv4 address. |

Startup variables whose name has PASS, TOKEN, SECRET, KEY, AUTH, GSLT or LICENSE in it, such as `RCON_PASSWORD`, never
keep their old or new value in the log. An empty value stays empty, so you can still see when one was set. This is
built in and follows the Redaction Rules setting.

## Export the audit log

Go to Admin, Activity, set the filters you want, then press **Export to CSV**. The file has the entries the table
shows, in the same order: time, event, user, email, IP, subjects and details. The IP is filled in only if your role
may see IP addresses. Details are already redacted, because redaction runs before an entry is saved.

Up to 50,000 entries are exported. Text that a spreadsheet would run as a formula gets a `'` in front.

## Locations

Find it at Admin, Locations, in the same menu group as Nodes. A location groups nodes by where they are.

1. Choose New location.
2. Type the Name, a short code such as uk or us-east. Use letters, numbers, dashes and underscores, up to 60.
3. Add a description if you want one, pick the Nodes and save.

A node can be in one location only, so nodes already placed elsewhere are not offered. The list shows how many nodes
and servers each location has.

## Migrator

Find it at Admin, Migrator. It brings users, nodes, ports, eggs and servers over from Pterodactyl 0.7 or 1.x, or from
another Pelican panel. Users keep their passwords.

1. Choose Download export script. Copy `dutc-export.php` to the old panel's machine.
2. On that machine run `php dutc-export.php /var/www/pterodactyl > dutc-export.json`, using the old panel's folder.
   The script only reads.
3. Upload `dutc-export.json` under "2. Upload the export", then choose Check file. "In the file" shows how many
   users, locations, nodes, eggs and servers it holds, and how many are already here.
4. Under "3. Match the eggs", pick an egg here for each old egg, or Import it from the file. Servers on an egg that
   is left out are skipped.
5. Choose Test import. It runs the import and undoes it. You see "Test import: nothing was kept" with the counts.
6. Choose Import and confirm. You see "Imported" with the counts and any warnings.
7. Point each node's Wings at this panel. Nothing is sent to the nodes before that. Servers keep their ids, so a node
   finds the files it already has.
8. Delete every copy of the export file. It holds password hashes. The panel deletes its uploaded copy itself.

Anything already here is reused or skipped: a user with the same email, a node with the same address, a location or
port that exists, and a server with the same id. Old Root Admins become Root Admins here. The Imports list shows the
last 10 imports.

## Troubleshooting

| What you see | What to do |
| --- | --- |
| "The catalogue could not be loaded. Try Refresh in a minute." | The egg index could not be fetched. Choose Refresh. |
| "Could not import" with an egg name | The reason is shown under the title. Fix it and import again. |
| "Could not check" in Egg updates | The source did not answer or is not an egg file. Check the egg's update URL. |
| "Could not update" with an egg name | The reason is shown under the title. Nothing was changed. |
| Bulk power sent nothing | The queue worker must be running. Check the panel's queue and its log. |
| "Its rules refuse that value on:" | Those eggs do not accept the new default. Pick a value their rules allow. |
| "No node has enough free memory, disk and CPU for this server." | Free up a node, or lower the limits. |
| "No node with room for this server has a free port. Add ports to a node first." | Add ports to a node. |
| The Egg Switching button is greyed out | Set `DUTC_EGG_SWITCHING` to true or false in the server environment. |
| "Set by the server environment, so not changed here:" | Change the named values in the server environment. |
| "That is not a valid regular expression." | Correct the pattern. Type it without delimiters. |
| "Upload the export file first." | Upload the file, then choose Check file again. |
| "This is not a file made by dutc-export.php." or "The file has no ... list." | Run the export again and upload it. |
| "The import failed, nothing was changed" | Read the reason shown, fix it and import again. |
| "Server ... was skipped:" with a reason | The reason says what was missing, for example its egg was left out. |
| "Username ... was taken here" | That user was given a new username, shown in the warning. Tell the user. |

## Known limits

- The Egg Catalog only lists eggs served from the pelican-eggs organisation on GitHub. Installed is matched by name.
- The egg update notice matches an egg without an update URL to the catalogue by name. Eggs no server uses are not
  checked. Changes to an egg's name, description or tags are not shown.
- Bulk power and the egg check need the panel's queue worker. Their results show after the jobs have run.
- Clone gives the new server one port. Files, databases and backups are not copied.
- Deleting an egg deletes the packages that use it.
- Switch groups do nothing while switching is off, and owners need DUTC Servers to switch.
- Redaction does not change audit log entries that are already saved. If a rule cannot be run on a piece of text,
  the whole text is replaced.
- The Migrator does not move subusers, databases, backups or schedules.
- The export file can be up to 50 MB. At most 8 warnings are shown after an import.
- A test import only counts eggs set to Import it from the file. It does not import them.
