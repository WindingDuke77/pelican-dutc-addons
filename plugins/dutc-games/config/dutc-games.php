<?php

// Which servers get each tool: a server's egg fits when its name contains one of "names" as whole words,
// or it has one of "tags" or "features". Case does not matter. Folders are inside the server's folder.
$gmod = ['Garrys Mod', "Garry's Mod", 'GMod'];

return [
    // Set in Admin, Plugins, DUTC Games, Settings (written to .env), like the FastDL bucket and CurseForge key below.
    // A tool that is off is not shown on any server.
    'tools' => [
        'mod_library' => (bool) env('DUTC_GAMES_MOD_LIBRARY', true),
        'backdoor_scanner' => (bool) env('DUTC_GAMES_BACKDOOR_SCANNER', true),
        'workshop' => (bool) env('DUTC_GAMES_WORKSHOP', true),
        'fastdl' => (bool) env('DUTC_GAMES_FASTDL', true),
        'fivem' => (bool) env('DUTC_GAMES_FIVEM', true),
        'rust' => (bool) env('DUTC_GAMES_RUST', true),
        'hytale' => (bool) env('DUTC_GAMES_HYTALE', true),
    ],

    // "Make a backup first" on mod installs and updates, when the server has a free backup slot.
    'backup_first' => (bool) env('DUTC_GAMES_BACKUP_FIRST', true),

    // The container mod scripts run in. It needs bash; the presets also use curl, unzip and git.
    'mod_library' => ['image' => 'ghcr.io/pelican-eggs/installers:debian'],

    'backdoor_scanner' => [
        'names' => $gmod,
        'tags' => [],
        'features' => [],
        'folders' => ['garrysmod/addons', 'garrysmod/lua', 'garrysmod/gamemodes', 'garrysmod/cache/srcds'],
        'max_files' => 20000,
        // Lua files bigger than this are skipped; .gma addon packs are opened up to gma_max_mb.
        'max_lua_kb' => 1024,
        'gma_max_mb' => 64,
        // Names that backdoors register for their net messages; a match inside util.AddNetworkString,
        // net.Receive or net.Start is reported.
        'net_names' => [
            'Sandbox_Armdupe', 'ZimbaBackDoor', 'SessionBackdoor', 'BackDoor', '_Defqon', 'nostrip', 'LickMeOut',
            'MoonMan', 'Im_SOCOOL', 'noclipcloakaesp_chat_text', '_CAC_ReadMemory', 'thereaper', 'jesuslebg',
            'zilnix', 'Fix_Keypads', '_blacksmurf', 'DarkRP_AdminWeapons', 'enablevac', 'Data.Repair', 'thefrenchenculer',
            'elfamosabackdoormdr', 'nostopthanks', 'mathislebg', '_GaySploit', 'pjHabrp9EY', 'NoOdium_ReadPing',
        ],
        // Text found in known backdoors and their control panels, matched anywhere in a file.
        'strings' => ['kvacdoor', 'kvac.cz', 'cipher-panel'],
    ],

    'workshop' => [
        'names' => $gmod,
        'tags' => [],
        'features' => [],
        'app_id' => 4000,
        'lua_file' => 'garrysmod/lua/autorun/server/workshop.lua',
        'download_folder' => 'garrysmod/addons',
    ],

    'fivem' => [
        'names' => ['FiveM', 'RedM', 'FXServer'],
        'tags' => [],
        'features' => [],
        // The egg unpacks fx.tar.xz in the server folder, which gives this folder.
        'folder' => 'alpine',
    ],

    'rust' => [
        'names' => ['Rust'],
        'tags' => [],
        'features' => [],
    ],

    'hytale' => [
        'names' => ['Hytale'],
        'tags' => [],
        'features' => [],
        'curseforge_game_id' => 70216,
        // CurseForge class id => folder. 9137 is Mods.
        'classes' => [9137 => 'Server/mods'],
        // The Modpack Manager plugin's key is used when this add-on has none of its own.
        'curseforge_own_key' => env('DUTC_GAMES_CURSEFORGE_API_KEY'),
        'curseforge_api_key' => env('DUTC_GAMES_CURSEFORGE_API_KEY') ?: env('MODPACK_MANAGER_CURSEFORGE_API_KEY'),
    ],

    'fastdl' => [
        'names' => [...$gmod, 'Counter-Strike: Source', 'Counter Strike Source', 'Team Fortress 2', 'Half-Life 2 Deathmatch', 'Day of Defeat: Source', 'Counter-Strike: Global Offensive'],
        'tags' => [],
        'features' => [],
        // The first of these that exists in the server folder is the game folder.
        'game_folders' => ['garrysmod', 'cstrike', 'tf', 'hl2mp', 'dod', 'csgo'],
        'folders' => ['maps', 'materials', 'models', 'sound', 'particles', 'resource'],
        'max_file_mb' => 200,
        // Where players download from: the bucket's public address, without a trailing slash. Each server
        // gets its own folder, named after its short id. Leave the bucket empty to turn FastDL off.
        'public_url' => env('DUTC_GAMES_FASTDL_URL'),
        'disk' => [
            'driver' => 's3',
            'key' => env('DUTC_GAMES_FASTDL_KEY'),
            'secret' => env('DUTC_GAMES_FASTDL_SECRET'),
            'region' => env('DUTC_GAMES_FASTDL_REGION', 'auto'),
            'bucket' => env('DUTC_GAMES_FASTDL_BUCKET'),
            'endpoint' => env('DUTC_GAMES_FASTDL_ENDPOINT'),
            'use_path_style_endpoint' => (bool) env('DUTC_GAMES_FASTDL_PATH_STYLE', false),
            'throw' => true,
        ],
    ],
];
