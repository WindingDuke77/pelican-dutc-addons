<?php

namespace WindingDuke77\DutcServers;

/** Which game an egg runs, told from its name and tags. Used for starter console buttons and idle shutdown. */
final class Games
{
    /** @param  string[]  $tags  the egg's tags
     *  @return ?string 'minecraft' (Java edition servers), 'rust', 'source' (Source engine games), or null */
    public static function kind(string $eggName, array $tags = []): ?string
    {
        $name = strtolower($eggName);
        $tags = array_map(fn ($tag) => strtolower((string) $tag), $tags);

        // Bedrock and its server ports speak another protocol; proxies have no world to save.
        if (preg_match('/bedrock|pocketmine|nukkit|velocity|bungee|waterfall/', $name)) {
            return null;
        }
        if (preg_match('/\brust\b/', $name) || in_array('rust', $tags, true)) {
            return 'rust';
        }
        if (preg_match('/minecraft|\bpaper|purpur|spigot|bukkit|folia|fabric|quilt|forge|sponge/', $name) || in_array('minecraft', $tags, true)) {
            return 'minecraft';
        }
        if (preg_match("/garry|gmod|counter[- ]?strike|\\bcs2\\b|\\bcs:?go\\b|team fortress|\\btf2\\b|left 4 dead|\\bl4d2?\\b|insurgency|day of defeat|half[- ]life|black mesa|no more room in hell/", $name)
            || array_intersect(['source', 'source engine'], $tags)) {
            return 'source';
        }

        return null;
    }

    /** How the add-on asks a game how many players are on: 'slp' (Minecraft Java) or 'a2s' (Source and Rust). */
    public static function protocol(?string $kind): ?string
    {
        return match ($kind) {
            'minecraft' => 'slp',
            'rust', 'source' => 'a2s',
            default => null,
        };
    }

    /** @return list<array{label: string, command: string, confirm: bool}> starter console buttons for a game */
    public static function starterButtons(?string $kind): array
    {
        $button = fn (string $label, string $command, bool $confirm = false) => ['label' => $label, 'command' => $command, 'confirm' => $confirm];

        return match ($kind) {
            'minecraft' => [$button('Save world', 'save-all'), $button('Players online', 'list'), $button('Reload whitelist', 'whitelist reload')],
            'rust' => [$button('Save', 'server.save'), $button('Status', 'status')],
            'source' => [$button('Status', 'status')],
            default => [],
        };
    }
}
