# DUTC Files guide

DUTC Files adds extras to the server file manager: a trash you can restore from, Git clone and pull, Quick Access
stars, a folder tree, folder upload, a hidden files switch, SFTP details, file history and disk use. Needs Pelican 1.0.0-rc.4 or a later 1.x.
It works on its own, with any theme.

## Install, update and uninstall

1. Go to Admin, Plugins, Import.
2. Pick `dutc-files.zip`, then Install.

To update, import the newer zip the same way.

- The trash is cleaned every hour by the panel's scheduler, so the panel's cron job must be running.
- Uninstalling drops the add-on's own tables: the stars, the saved Git sources, the list of what is in each trash and
  the file history.
  The `.dutc-trash` folder on each server is not removed, so empty each trash first if you want that space back.

## Settings

Open Admin, Plugins, DUTC Files, Settings. Values are saved to the panel's `.env` file. A part that is off is not
shown, and Pelican's own file manager works as usual.

| Setting | .env name | Default | What it does |
|---|---|---|---|
| Deleting moves files to a trash first | `DUTC_FILES_TRASH` | On | Off: the file manager deletes straight away. |
| Days files stay in the trash | `DUTC_FILES_TRASH_DAYS` | 7 | 1 to 90. Shown only while the trash is on. |
| Git clone and pull | `DUTC_FILES_GIT` | On | Shows the Git button. |
| Stars and the Quick Access box | `DUTC_FILES_QUICK_ACCESS` | On | Shows the star on each row and the Quick Access box. |
| Folder tree | `DUTC_FILES_FOLDER_TREE` | On | Shows the Folders box. |
| Upload folder | `DUTC_FILES_UPLOAD_FOLDER` | On | Adds Upload folder to the New menu. |
| Hidden files switch | `DUTC_FILES_HIDDEN_FILES` | On | Shows the Hidden files button. |
| SFTP Details | `DUTC_FILES_SFTP_DETAILS` | On | Shows the SFTP Details button. |
| Search text inside files | `DUTC_FILES_TEXT_SEARCH` | On | Shows the Search text button. |
| Check before save | `DUTC_FILES_SAVE_CHECK` | On | Saving a .json, .yml or .yaml file that does not parse asks first. Off: the editor saves as Pelican does. |
| File history | `DUTC_FILES_HISTORY` | On | Keeps the last 10 versions of each file saved in the editor, and shows the History button. Off: nothing is kept and the button is gone. Versions already kept stay in the database. |
| Disk use | `DUTC_FILES_DISK_USE` | On | Shows the Disk use button and page. |

- With the trash off, files already in the trash can still be restored. The Trash button stays until it is empty.
- A new number of days applies to files deleted from then on. Files already in the trash keep their date.
- A value set by the server environment (Docker, for example) cannot be changed here. Saving then says "Set by the
  server environment, so not changed here" and names the values. Change those where the environment is set.

## Permissions

The add-on adds no role permissions, so there is nothing to set in Admin, Roles. Everything follows the server's own
permissions. A subuser needs these:

| Permission | What it allows |
|---|---|
| `file.read` | See the star column, Quick Access, the folder tree, the Trash button and the Trash page. |
| `file.create` | Upload folder, Git Clone, and Restore on the Trash page. |
| `file.delete` | Move files to the trash, Delete for good and Empty trash. |
| `file.create` and `file.delete` | Git Pull, because the old copy goes to the trash. |
| `file.sftp` | SFTP Details. |
| `file.read` | Search text. |
| `file.read` | Disk use. |
| `file.read` | The History button in the editor, and the text of each version. |
| `file.update` | Restore in History. |

New File, New Folder and Download from URL are Pelican's own buttons and keep Pelican's own permission checks.

## The file list toolbar

The add-on changes the file list page only. Its toolbar holds Hidden files, the New menu (New File, New Folder, Upload
folder, Download from URL), Pelican's upload button, SFTP Details, Git, Trash, Search text, Disk use and the search
box.

- Upload folder: click New, Upload folder, and pick a folder. It goes into the folder you are in, through Pelican's
  own uploader, with its sub-folders.
- Hidden files: click it to hide or show files and folders whose name starts with a dot. The choice is remembered in
  that browser only.
- SFTP Details: shows the Host (for example `sftp://node.example.com:2022`), the Username (your panel username, a dot,
  then the server's short id, for example `user.1a2b3c4d`) and a Launch SFTP button. The password is the one you
  sign in to the panel with. SSH keys added to your account work too. Use SFTP, not FTP or FTPS.

## Trash

1. Delete a file or folder in the file manager, or select several and delete them.
2. Confirm with Move to trash. The files stay in the trash for the set number of days, then are deleted for good.
   To skip the trash, press Delete for good in the same box instead. That cannot be undone.
3. To get one back, click Trash in the toolbar, then Restore on its row. It goes back to where it was.

The Trash page lists Name, Was in, Size, Deleted and Gone for good. Delete for good removes one item now. Empty trash
removes everything. Back to files returns to the file list. The page is not in the server menu. Open it from the
Trash button, which shows how many items the trash holds.

Good to know:

- The trash is the `.dutc-trash` folder in the server folder. It is kept out of the file list and the folder tree.
- The trash counts towards the server's disk limit. Backups leave it out.
- When a server has used 90% or more of a set disk limit, deleting skips the trash. The box then offers only Delete
  for good and warns that it cannot be undone. If the disk fills up while the box is open, Move to trash deletes
  nothing and says so. Delete again to get the Delete for good box.
- Files deleted together go to the trash in one step and share a folder inside `.dutc-trash`. Each still has its own
  row on the Trash page.
- Deleting a single file inside `.dutc-trash` by hand (for example from a folder in the trash) keeps the rest of
  that item listed. Deleting a whole item there removes its row too.
- Stars and saved Git sources for a deleted file or folder are removed with it.

## Git

Clone downloads the latest copy of a public GitHub, GitLab or Codeberg repository into the folder you are in.

1. Click Git, Clone.
2. Enter the Repository address (the repository's https web address), the Branch (starts as `main`) and, if you want,
   a Folder name. Leave Folder name empty to use the repository name.
3. Click Clone.

To update later, open the cloned folder and click Git, Pull, then confirm. The panel downloads the latest copy of the
saved branch. The old folder goes to the trash first, so local changes can be restored from there. Pull uses the
trash even when the trash setting is off. Pull is greyed out in folders that were not cloned here.

## Search text

Pelican's own search finds file names. Search text finds text inside files.

1. Open the folder to search in, then click Search text in the toolbar.
2. Type the text, for example `max-players`, and press Search. Tick Regular expression to search with a pattern.
3. Results are grouped by file, with the line number and the line. Click one to open the file in the editor.

The search looks in the folder you are in and the folders below it, up to 8 levels deep. It reads text files only
(config, properties, JSON, YAML, TOML, scripts and the like) of up to 512 KB each. It skips logs, worlds, caches,
`.git`, `node_modules` and the trash. Letter case does not matter. Each search is written to the audit log.


- Click the star on a row to add it to Quick Access. Click it again to remove it.
- The Quick Access box lists your stars. A folder opens in the file list, a file opens in the editor. Clear removes
  all of them. Stars are kept per user and per server.
- The Folders box is a tree of the server's folders. Click the arrow to open a folder and its name to go there.

## Check before save

When you save a `.json`, `.yml` or `.yaml` file in the editor, the panel checks that it still parses. A file that
parses saves as usual. One that does not is not saved yet. A box names the mistake, with the line number when it is
known. Click Cancel to go back and fix it, or Save anyway to save it as it is. Empty files and other file types save
without a check. YAML tags such as `!secret` are allowed.

## File history

Each time you save a file in the editor, the panel keeps the text it had before. The last 10 versions of each file
are kept in the panel database.

1. Open the file in the editor, then click History at the top.
2. The list shows each version with when it was saved over, who saved, and its size. The newest is first.
3. Click a version to see its text below the list.
4. To go back to it, click Restore. What the file holds now is kept as a version first, so a restore can be undone
   the same way. The editor then reloads with the restored text. Unsaved changes in the editor are lost.

Good to know:

- Only saves in the panel's editor are kept. Uploads, SFTP and the game itself do not make versions.
- Files over 1 MiB, binary files and empty files are not kept. A save that changes nothing does not make a version.
- Each restore is written to the audit log.
- Deleting a server deletes its file history.

## Disk use

Disk use shows what takes up space in a folder.

1. Open the folder in the file list, then click Disk use in the toolbar.
2. The page counts the files in that folder and the folders below it, reading 8 folders at a time. A server with a few hundred folders takes a few seconds.
3. It lists the 20 biggest folders and the 20 biggest files, biggest first. A folder's size counts everything inside
   it, at any depth. Click a folder to open it. Click a file to open the folder it is in.

The count is kept for 2 minutes per folder, so reloading the page is quick. It walks up to 12 levels deep, reads up to
50,000 files and folders, and stops after 30 seconds. When it stops early, the page says so and the sizes count only
what was read. Open a smaller folder to see more. Links are not followed. The trash counts too.

## Troubleshooting

| Message | What to do |
|---|---|
| "Could not move that to the trash" | The message gives the reason and how many went to the trash before it stopped (those are on the Trash page). Fix that, then try again. |
| "Nothing was deleted", "The server ran low on disk space while the box was open" | Delete again. The box now offers Delete for good. |
| "That path is too long for the trash." | Rename a folder above it to something shorter first. |
| "The folder it was in ... no longer exists." | Create that folder again, then restore. |
| "Something called ... is already in ..." | Rename or move the file that has the same name, then restore. |
| "Deleted for good", "The server is nearly out of disk space, so the trash was skipped." | Expected at 90% of the disk limit. Empty the trash or free space. |
| "Some items are past ... days and still here" | The panel's scheduler is not running. Check the cron job that runs `php artisan schedule:run`. |
| "Use a public GitHub, GitLab or Codeberg repository address and a branch name." | Use the https address of a public repository on one of those three sites. |
| "Could not download that repository." | Check the address, that it is public, and the branch name (often `main` or `master`). |
| "Something called ... is already in this folder." | Pick another Folder name, or delete the old folder first. |
| "Folder names can use letters, numbers, dots, dashes and underscores." | Change the Folder name. |
| "That path is too long to star" | Quick Access keeps paths up to 700 characters. |
| "Close a folder first" | The tree keeps up to 40 folders open. |
| "This file has a mistake" | Fix the line it names, then save. If the game reads the file anyway, click Save anyway. |
| "No older versions yet" | Versions are made when the file is saved in the editor. Save it once, and the next save keeps the version before. |
| "Could not restore that version" | The node did not answer. Try again in a moment. The file was not changed. |
| "Could not count the files" | The node did not answer. Reload the page to try again. |

## Known limits

- Git downloads the repository's archive: no history, no submodules and no private repositories.
- Files deleted over SFTP skip the trash.
- Wings moves a batch of files in parallel. If it fails part way, the ones already moved are listed on the Trash page,
  but their stars and the audit log entry are not updated.
- The size on the Trash button counts single files. A folder in the trash shows as "Folder" and is not counted.
- The Hidden files choice is per browser, not per user.
- The folder tree goes nine folders deep.
- Search text reads up to 400 files and shows up to 200 matches, and stops after 45 seconds. Search a smaller folder
  when it says it stopped. The node reads each file one at a time, so a big folder is slow.
- File history keeps versions of saves in the editor only, and only files up to 1 MiB.
- Disk use adds up file sizes from the node's folder listing. That can differ a little from the disk use the panel
  shows for the server.
