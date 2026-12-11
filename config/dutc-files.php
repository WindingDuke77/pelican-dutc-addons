<?php

// Set in Admin, Plugins, DUTC Files, Settings (written to .env). A part that is off is simply not shown; Pelican's own
// file manager works as usual.
return [
    // Deleting moves files to a trash in the server's folder for this many days, so they can be restored.
    'trash' => (bool) env('DUTC_FILES_TRASH', true),
    'trash_days' => (int) env('DUTC_FILES_TRASH_DAYS', 7),
    // Clone and pull public GitHub, GitLab and Codeberg repositories.
    'git' => (bool) env('DUTC_FILES_GIT', true),
    // Stars on files and folders, listed in the Quick Access box.
    'quick_access' => (bool) env('DUTC_FILES_QUICK_ACCESS', true),
    'folder_tree' => (bool) env('DUTC_FILES_FOLDER_TREE', true),
    'upload_folder' => (bool) env('DUTC_FILES_UPLOAD_FOLDER', true),
    'hidden_files' => (bool) env('DUTC_FILES_HIDDEN_FILES', true),
    'sftp_details' => (bool) env('DUTC_FILES_SFTP_DETAILS', true),
    // Search text inside the files of a folder.
    'text_search' => (bool) env('DUTC_FILES_TEXT_SEARCH', true),
    // Saving a .json, .yml or .yaml file that does not parse asks first.
    'save_check' => (bool) env('DUTC_FILES_SAVE_CHECK', true),
    // Keep the last 10 versions of each file saved in the editor, with Restore.
    'history' => (bool) env('DUTC_FILES_HISTORY', true),
    // The biggest folders and files under a folder.
    'disk_use' => (bool) env('DUTC_FILES_DISK_USE', true),
];
