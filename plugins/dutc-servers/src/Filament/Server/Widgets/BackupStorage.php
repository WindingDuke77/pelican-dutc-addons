<?php

namespace WindingDuke77\DutcServers\Filament\Server\Widgets;

use App\Enums\SubuserPermission;
use App\Models\Server;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Livewire\Attributes\Locked;

/** "Backup storage" and "Total backups" boxes above the backup list. */
class BackupStorage extends StatsOverviewWidget
{
    #[Locked]
    public ?int $serverId = null;

    protected int|string|array $columnSpan = 'full';

    public function mount(): void
    {
        $this->serverId = Filament::getTenant()?->getKey();
    }

    public static function canView(): bool
    {
        $server = Filament::getTenant();

        return $server instanceof Server && (bool) user()?->can(SubuserPermission::BackupRead, $server);
    }

    protected function getStats(): array
    {
        $server = $this->serverId ? Server::query()->find($this->serverId) : null;

        if (!$server) {
            return [];
        }

        $bytes = (int) $server->backups()->where('is_successful', true)->sum('bytes');
        $limit = (int) ($server->backup_limit ?? 0);

        return [
            Stat::make('Backup storage', convert_bytes_to_readable($bytes, 1))
                ->description('Space used by finished backups'),
            Stat::make('Total backups', $server->backups()->count() . ' / ' . $limit)
                ->description($limit ? 'Backups this server may keep' : 'This server may not make backups'),
        ];
    }
}
