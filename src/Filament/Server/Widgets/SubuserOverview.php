<?php

namespace WindingDuke77\DutcServers\Filament\Server\Widgets;

use App\Enums\SubuserPermission;
use App\Models\ActivityLog;
use App\Models\Server;
use Filament\Facades\Filament;
use Filament\Widgets\Widget;
use Livewire\Attributes\Locked;

/** "Subusers", "Without 2FA" and "Recent changes" above the subuser list, as in the old panel. */
class SubuserOverview extends Widget
{
    protected string $view = 'dutc-servers::subuser-overview';

    protected int|string|array $columnSpan = 'full';

    #[Locked]
    public ?int $serverId = null;

    public function mount(): void
    {
        $this->serverId = Filament::getTenant()?->getKey();
    }

    public static function canView(): bool
    {
        $server = Filament::getTenant();

        return $server instanceof Server && (bool) user()?->can(SubuserPermission::UserRead, $server);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $server = $this->serverId ? Server::query()->find($this->serverId) : null;

        if (!$server) {
            return ['total' => 0, 'without2fa' => 0, 'changes' => collect()];
        }

        $users = $server->subusers()->with('user')->get()->pluck('user')->filter();

        $changes = ActivityLog::query()
            ->where('event', 'like', 'server:subuser.%')
            ->whereHas('subjects', fn ($query) => $query->where('subject_type', $server->getMorphClass())->where('subject_id', $server->id))
            ->with('actor')
            ->latest('timestamp')
            ->limit(5)
            ->get();

        return [
            'total' => $users->count(),
            // App codes or email codes both count as two-factor sign-in.
            'without2fa' => $users->filter(fn ($user) => blank($user->mfa_app_secret) && !$user->mfa_email_enabled)->count(),
            'changes' => $changes,
        ];
    }
}
