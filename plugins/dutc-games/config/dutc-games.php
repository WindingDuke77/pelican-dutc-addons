<?php

// Which servers get each tool: a server's egg fits when its name contains one of "names" as whole words,
// or it has one of "tags" or "features". Case does not matter. Folders are inside the server's folder.
$gmod = ['Garrys Mod', "Garry's Mod", 'GMod'];

return [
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
        // The Modpack Manager plugin's key is used when this one is empty.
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
