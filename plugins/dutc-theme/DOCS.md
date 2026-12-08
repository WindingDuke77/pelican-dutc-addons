# DUTC Theme guide

DUTC Theme is a dark slate theme for Pelican. It gives the server list cards, adds a sidebar with a live summary of
the server, puts the server menu in groups and makes the console roomier.

Needs Pelican 1.0.0-rc.4 or a later 1.x. It works on its own. Some extras use other add-ons:

- DUTC Servers adds favourite stars to the cards and the sidebar.
- DUTC Network shows a server's domain instead of its IP and port.
- The Player Counter plugin adds players to the cards and the sidebar.

## Install, update and uninstall

1. Go to Admin, Plugins, Import.
2. Pick `dutc-theme.zip`.
3. Press Install. The panel builds the theme's CSS.
4. Go to Admin, Settings and choose the theme under Default theme.

The CSS build needs Node.js and yarn on the panel host. The Docker image has them.

To update, import the newer zip the same way.

On Docker, a new panel image comes without the theme's built CSS. The theme notices on the next page view and
rebuilds it on the queue worker. This takes a minute or two, and the panel works but is unstyled until it is done.

The theme has no database tables, so uninstalling leaves no data behind.

## Settings

Open Admin, Plugins, DUTC Theme, Settings. Saving shows "Settings saved". The first three only do something while
the add-on or plugin they use is enabled. The form says so under each switch.

| Setting | .env name | Default | What it does |
|---|---|---|---|
| Favourite stars on server cards and in the sidebar | `DUTC_THEME_FAVOURITES` | On | Shows the stars. Uses DUTC Servers. |
| A server's domain instead of its IP and port | `DUTC_THEME_DOMAINS` | On | Shows the primary domain. Uses DUTC Network. |
| Players on server cards and in the sidebar | `DUTC_THEME_PLAYERS` | On | Shows player counts. Uses the Player Counter plugin. |
| Keep the console graphs while a server is off | `DUTC_THEME_OFFLINE_GRAPHS` | On | The graphs stay, empty, so the page does not jump. |
| Web addresses in notifications open in a new tab | `DUTC_THEME_NOTIFICATION_LINKS` | On | Turns http and https addresses into links. |
| Let users pick light mode | `DUTC_THEME_LIGHT_MODE` | Off | See Light mode below. |

## Permissions

The theme adds no permissions of its own. It checks two things that Pelican already has:

| Check | What it allows |
|---|---|
| Access to the admin panel | Shows "Administrate" in the menu and the "Admin Area" icon in the sidebar. |
| `update server` (Admin, Roles) | The "Manage" icon on a card opens the server's admin page. Others get the server's settings page. |

## Who sees the theme

A user sees the theme when it is the panel default, or when they have picked it themselves. Only those users get the
cards, the grouped server menu, the empty console graphs and dark mode. Dark mode is forced for them unless light
mode is allowed in Settings. Everyone else keeps Pelican's own look.

### Light mode

Turn on **Let users pick light mode** in Settings. Users on the theme can then choose light, dark or system in their
profile, as with Pelican's own look. Light mode is the same theme, with the same layout, in light colours. The
console's terminal stays dark in both modes.
With DUTC Panel's brand colour set, light mode uses darker shades of it so text stays readable.

One part is for all users while the add-on is enabled: the menu on the server list page. It holds "My Servers",
"Account Settings", "API Keys", "SSH Keys" and, for users with admin access, "Administrate". A user who prefers the
top bar keeps it.

## Server cards

The server list shows one card per server. Each card has:

- A status dot, and a star when DUTC Servers is enabled.
- The server's name, its short ID, its address and its node.
- "Console" and "Manage" icons.
- CPU, memory and disk, and players when the Player Counter plugin can query the game.

Click a card to open the server. Cards refresh every 15 seconds. The page heading shows how many servers you have and
how many are online. The list has a search box only. Pelican's egg and owner filters are hidden on the card view.
Wide screens, from 1536 pixels, show three cards a row.

## The sidebar and live summary

On server pages the sidebar starts with a summary of the server: its name, address, status, CPU, RAM, Disk and
Players. It refreshes every 10 seconds. With DUTC Servers the star is here too.

The bottom of the sidebar shows your role (Admin or User), a "Sign out" button and, for users with admin access, an
"Admin Area" icon.
Under every page is a line with the panel host's name and the Pelican version.

## The grouped server menu

The server menu is laid out like this. A page only shows if Pelican or another add-on provides it.

| Group | Pages |
|---|---|
| Top, no group | Console, Files, Server Options (Pelican's Startup page) |
| System | Schedules, Server Details, Usage History, Audit Logs, Webhooks, Mounts |
| Management | Databases, Backups, Subusers |
| Advanced | Server Actions (Pelican's Settings page), Port Allocations, Resource Limits, Server Splitter |
| Tools | Domains, Subdomains, Players, Modpack Manager, Plugin Manager, Mod Library, Custom Domains, other game tools |

System starts closed. Click a group heading to open or close it. Pages the theme does not know stay at the top,
after Server Options. The link to the admin area is labelled "Administrate" and sits at the bottom. Pages the theme
does not rename, such as the console, files, schedules, databases and backups, keep Pelican's own label.

## The console extras

The console has a title bar with three extras, left of Pelican's copy and download buttons:

- Uptime, shown while the server has been up for a minute or more.
- "Command history": the last 15 commands. Click one to put it back in the command box.
- "Open in a new window": the console alone in its own window.

You can also drag the console's bottom edge to make it taller or shorter. The height is remembered in that browser.
The power buttons sit under the console, and the graphs come after them, two per row. The graphs show units on the
labels and the values of every series under the pointer.

The console uses the JetBrains Mono font, loaded from fonts.bunny.net. A console font or size that a user picked in
their profile is left alone.

## The phone layout

- Below 1280 pixels wide, the server list heading stacks: title and counts, then search, then the tabs.
- Below 1024 pixels, the console starts near the top of the page.
- Below 768 pixels, page titles line up on the left, card figures take two rows and each console graph gets the full
  width.

## Troubleshooting

| What you see | What to do |
|---|---|
| "Set by the server environment, so not changed here" | Those values are set outside `.env`, for example in Docker. Change them there. |
| "Uses ..., which is not enabled here, so this changes nothing until it is." | Enable that add-on or plugin in Admin, Plugins. |
| The panel is unstyled after a new Docker image | Wait a minute or two. The rebuild needs the queue worker and a queue other than `sync`. It is tried at most once an hour. |
| No stars on the cards | Enable DUTC Servers, and check the favourites switch in both add-ons' Settings. |
| No players on a card | Enable the Player Counter plugin. Games it cannot query show no player line. |
| A user does not see the theme | Set it in Admin, Settings, Default theme, or have the user pick it. |

If a page breaks after a panel update, disable the add-on in Admin, Plugins.

## Known limits

- In light mode the console's terminal keeps its dark colours.
- The styles lean on the page markup of Pelican 1.0.0-rc.4 and Filament 4. After a panel update, check the server
  list, the console page and the sidebar.
- With the queue set to `sync`, the theme does not rebuild its CSS by itself.
- The console font is fetched from fonts.bunny.net, so each browser needs to reach that site to get it.
- The line under each page shows the panel host's name to signed-in users.
- Text added by the theme is English only.
