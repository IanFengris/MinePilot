{{-- MinePilot — AI assistant for Minecraft servers on Pelican Panel. Copyright (C) 2026 IanFengris. GPL-3.0-only with additional terms; see LICENSE and NOTICE. --}}
{{-- Notice above the chat. $banner: MinePilot\Filament\Server\Support\Banner --}}
<div class="mp-banner mp-banner--{{ $banner->level }}" role="alert">
    <x-filament::icon icon="tabler-alert-triangle" class="mp-icon" />
    <span>{{ $banner->message }}</span>
    @if ($banner->actionUrl !== null)
        <x-filament::link :href="$banner->actionUrl">{{ $banner->actionLabel }}</x-filament::link>
    @endif
</div>
