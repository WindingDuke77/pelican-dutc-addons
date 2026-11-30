@auth
    @if (user()?->canAccessPanel(\Filament\Facades\Filament::getPanel('admin')))
        <a href="{{ \Filament\Facades\Filament::getPanel('admin')->getUrl() }}" class="slate-admin-link" title="Admin Area" aria-label="Admin Area">
            <x-filament::icon icon="tabler-settings-2" class="slate-ico" />
        </a>
    @endif
    <div class="slate-userbar">
        <span class="slate-role">{{ user()?->isAdmin() ? 'Admin' : 'User' }}</span>
        <form method="post" action="{{ filament()->getLogoutUrl() }}">
            @csrf
            <button type="submit" class="slate-logout" title="Sign out" aria-label="Sign out">
                <x-filament::icon icon="tabler-logout" class="slate-ico" />
            </button>
        </form>
    </div>
@endauth
