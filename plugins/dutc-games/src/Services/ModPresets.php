<?php

namespace WindingDuke77\DutcGames\Services;

/** Starting points for a mod's two scripts; the admin changes the lines at the top. */
final class ModPresets
{
    private const HEAD = "#!/bin/bash\n# Runs while the server is stopped. The server's files are in /mnt/server.\nset -euo pipefail\ncd /mnt/server\n\n";

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_map(fn (array $preset) => $preset[0], self::all());
    }

    /** @return array{install: string, uninstall: string}|null */
    public static function get(?string $key): ?array
    {
        $preset = self::all()[$key] ?? null;

        return $preset ? ['install' => self::HEAD . $preset[1], 'uninstall' => self::HEAD . $preset[2]] : null;
    }

    /** @return array<string, array{string, string, string}> key => label, install, uninstall */
    private static function all(): array
    {
        return [
            'mc-plugin' => self::file('Minecraft plugin (Paper, Spigot)', 'plugins', 'MyPlugin.jar'),
            'mc-mod' => self::file('Minecraft mod (Forge, Fabric, NeoForge)', 'mods', 'my-mod.jar'),
            'mc-datapack' => self::file('Minecraft datapack', 'world/datapacks', 'my-datapack.zip'),
            'mc-modpack' => self::zip('Minecraft mods from a zip', 'mods', ''),
            'rust' => self::file('Rust plugin (Oxide, uMod)', 'oxide/plugins', 'MyPlugin.cs'),
            'gmod' => self::zip('Garry\'s Mod addon from a zip', 'garrysmod/addons', 'my_addon'),
            'sourcemod' => self::file('SourceMod plugin (Counter-Strike: Source)', 'cstrike/addons/sourcemod/plugins', 'my_plugin.smx'),
            'bepinex' => self::file('BepInEx plugin (Valheim and others)', 'BepInEx/plugins', 'MyPlugin.dll'),
            'fivem' => self::git('FiveM resource from git', 'resources', 'my_resource'),
            'empty' => ['Empty script', "# Your commands here\n", "# Your commands here\n"],
        ];
    }

    /** @return array{string, string, string} */
    private static function file(string $label, string $folder, string $file): array
    {
        $place = "FOLDER=\"$folder\"\nFILE=\"$file\"\n";

        return [$label, 'URL="' . ModRunner::PLACEHOLDER . "\"\n$place\nmkdir -p \"\$FOLDER\"\ncurl -fsSL -o \"\$FOLDER/\$FILE\" \"\$URL\"\necho \"Saved \$FOLDER/\$FILE\"\n",
            "$place\nrm -f \"\$FOLDER/\$FILE\"\necho \"Removed \$FOLDER/\$FILE\"\n"];
    }

    /**
     * With a $name the zip goes in a folder of its own. Without one its files are listed at install, so uninstall removes
     * only those.
     *
     * @return array{string, string, string}
     */
    private static function zip(string $label, string $folder, string $name): array
    {
        $url = 'URL="' . ModRunner::PLACEHOLDER . "\"\n";
        $get = "curl -fsSL -o /tmp/mod.zip \"\$URL\"\n";
        if ($name !== '') {
            $place = "FOLDER=\"$folder/$name\"\n";

            return [$label, "$url$place\n{$get}mkdir -p \"\$FOLDER\"\nunzip -o -q /tmp/mod.zip -d \"\$FOLDER\"\necho \"Unpacked to \$FOLDER\"\n",
                "$place\nrm -rf \"./\${FOLDER:?}\"\necho \"Removed \$FOLDER\"\n"];
        }

        $place = "FOLDER=\"$folder\"\n# The list of files from the zip, so uninstall removes only those\nLIST=\".dutc-mods/my-pack.txt\"\n";

        return [$label, "$url$place\n{$get}mkdir -p \"\$FOLDER\" .dutc-mods\nunzip -Z1 /tmp/mod.zip > \"\$LIST\"\nunzip -o -q /tmp/mod.zip -d \"\$FOLDER\"\necho \"Unpacked to \$FOLDER\"\n",
            "$place\nif [ -f \"\$LIST\" ]; then\n  while IFS= read -r file; do\n    if [ -f \"\$FOLDER/\$file\" ]; then rm -f \"\$FOLDER/\$file\"; fi\n  done < \"\$LIST\"\n  rm -f \"\$LIST\"\nfi\necho \"Removed the files from \$FOLDER\"\n"];
    }

    /** @return array{string, string, string} */
    private static function git(string $label, string $folder, string $name): array
    {
        $place = "FOLDER=\"$folder/$name\"\n";

        return [$label, 'URL="' . ModRunner::PLACEHOLDER . "\"\n$place\nrm -rf \"./\${FOLDER:?}\"\ngit clone --depth 1 \"\$URL\" \"\$FOLDER\"\necho \"Cloned to \$FOLDER\"\n",
            "$place\nrm -rf \"./\${FOLDER:?}\"\necho \"Removed \$FOLDER\"\n"];
    }
}
