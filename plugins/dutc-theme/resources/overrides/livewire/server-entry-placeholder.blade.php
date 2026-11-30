{{-- Slate theme users get the old panel's card, everyone else Pelican's own. No @if here: Livewire takes the first
     element as the component's root, and @if puts hidden markers before it, which nests the card in the placeholder. --}}
{!! \WindingDuke77\DutcTheme\DutcThemePlugin::active()
    ? view('dutc-theme::server-card-placeholder', \Illuminate\Support\Arr::except(get_defined_vars(), ['__data', '__path']))->render()
    : view()->file(resource_path('views/livewire/server-entry-placeholder.blade.php'), \Illuminate\Support\Arr::except(get_defined_vars(), ['__data', '__path']))->render() !!}
