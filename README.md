# DUTC Files

File manager extras for [Pelican](https://pelican.dev). Part of
[DUTC add-ons by WindingDuke77](https://github.com/WindingDuke77/pelican-dutc-addons). GPL-3.0, credit kept (see
`LICENSE` and `NOTICE.md`).

Full guide: [DOCS.md](DOCS.md).

## What it adds
- **Trash**: deleting moves files to a 7-day trash you can restore from. A server near its disk limit deletes for good
  instead, and says so first. Backups leave the trash out.
- **Git**: clone a public GitHub, GitLab or Codeberg repository into a folder, and pull the latest copy later (the old
  copy goes to the trash).
- **Quick Access**: star files and folders to keep them one click away.
- **Folder tree** beside the file list.
- **Upload folder**, **Download from URL**, **New file** and **New folder** in one New menu.
- **Hidden files** switch and **SFTP Details** (host, username and a Launch SFTP link).
- **Check before save**: saving a JSON or YAML file that does not parse asks first and names the mistake, with a Save
  anyway button.
- **File history**: the last 10 versions of each file saved in the editor, with Restore.
- **Disk use**: the 20 biggest folders and files under a folder.

Everything goes through Wings, so disk limits and permissions apply as usual. Subusers only see what their permissions
allow.

## Settings
Admin, Plugins, DUTC Files, Settings turns each part on or off and sets how many days files stay in the trash (1 to
90). With the trash off, deleting is for good; files already in the trash can still be restored.

## Install
Admin, Plugins, Import, pick `dutc-files.zip`, then Install.

## Known limits
Git downloads the repository's archive: no history, submodules or private repositories. Files deleted over SFTP skip
the trash.

## Works with
Pelican 1.0.0-rc.4 or a later 1.x, any theme. Works on its own.
