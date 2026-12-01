<?php

namespace WindingDuke77\DutcTheme\Navigation;

use App\Enums\TablerIcon;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Navigation\NavigationManager;
use WindingDuke77\DutcTheme\DutcThemePlugin;
use Throwable;

/** Lays the server menu out like the old panel: Console, Files, Server Options, then System, Management, Advanced and Tools. */
class SlateNavigationManager extends NavigationManager
{
    /** Last part of each page's address => [group, label]. A null label keeps Pelican's own. */
    private const SERVER_MENU = [
        // Server Options is the startup page (launch options, variables, version switch), and Pelican's
        // Settings page (rename, reinstall, SFTP) is Server Actions under Advanced.
        'console' => [null, null],
        'files' => [null, null],
        'startup' => [null, 'Server Options'],
        'schedules' => ['System', null],
        'details' => ['System', 'Server Details'],
        'usage-history' => ['System', 'Usage History'],
        'activities' => ['System', 'Audit Logs'],
        'webhook' => ['System', 'Webhooks'],
        'mounts' => ['System', null],
        'databases' => ['Management', null],
        'backups' => ['Management', null],
        'backup-explorer' => ['Management', 'Backup Explorer'],
        'subusers' => ['Management', 'Subusers'],
        'settings' => ['Advanced', 'Server Actions'],
        'allocations' => ['Advanced', 'Port Allocations'],
        'server-resource-page' => ['Advanced', 'Resource Limits'],
        'splitter' => ['Advanced', 'Server Splitter'],
        'subdomains' => ['Tools', 'Domains'],
        'game-subdomains' => ['Tools', 'Subdomains'],
        'players' => ['Tools', null],
        'modpacks' => ['Tools', 'Modpack Manager'],
        'mods' => ['Tools', 'Plugin Manager'],
        'mod-library' => ['Tools', 'Mod Library'],
        'custom-domains' => ['Tools', 'Custom Domains'],
        'workshop' => ['Tools', null],
        'backdoor-scanner' => ['Tools', null],
        'fastdl' => ['Tools', null],
        'fivem-versions' => ['Tools', null],
        'rust-plugins' => ['Tools', null],
        'hytale-mods' => ['Tools', null],
    ];

    /** Group => starts collapsed. Filament refuses icons on a group whose items have icons, so slate.css draws them. */
    private const GROUPS = [
        'System' => true,
        'Management' => false,
        'Advanced' => false,
        'Tools' => false,
    ];

    public function get(): array
    {
        $groups = parent::get();

        // Users on another theme keep Pelican's menu; the group icons only exist in this theme's CSS.
        if ($this->panel->getId() !== 'server' || !DutcThemePlugin::active()) {
            return $groups;
        }

        try {
            return $this->regroup($groups);
        } catch (Throwable $exception) {
            // A menu Pelican laid out is better than no menu.
            report($exception);

            return $groups;
        }
    }

    /**
     * @param  array<NavigationGroup>  $groups
     * @return array<NavigationGroup>
     */
    private function regroup(array $groups): array
    {
        $order = array_flip(array_keys(self::SERVER_MENU));
        $slug = fn (NavigationItem $item): string => basename((string) parse_url((string) $item->getUrl(), PHP_URL_PATH));

        $top = [];
        $tail = [];
        $grouped = array_fill_keys(array_keys(self::GROUPS), []);

        $items = collect($groups)
            ->flatMap(fn (NavigationGroup $group) => collect($group->getItems()))
            ->sortBy(fn (NavigationItem $item): int => $order[$slug($item)] ?? 999);

        foreach ($items as $item) {
            if (str_contains((string) $item->getUrl(), '/admin/')) {
                $tail[] = $item->label('Administrate')->icon(TablerIcon::Shield);

                continue;
            }

            [$group, $label] = self::SERVER_MENU[$slug($item)] ?? [null, null];

            if ($label) {
                $item->label($label);
            }

            if ($group) {
                $grouped[$group][] = $item;
            } else {
                $top[] = $item;
            }
        }

        $result = [NavigationGroup::make()->items($top)];

        foreach (self::GROUPS as $name => $collapsed) {
            if ($grouped[$name]) {
                // collapsed() also sets collapsible(), so collapsible() has to come second.
                $result[] = NavigationGroup::make($name)->collapsed($collapsed)->collapsible()->items($grouped[$name]);
            }
        }

        if ($tail) {
            $result[] = NavigationGroup::make()->items($tail);
        }

        return $result;
    }
}
