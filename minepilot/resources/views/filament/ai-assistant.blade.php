{{-- MinePilot — AI assistant for Minecraft servers on Pelican Panel. Copyright (C) 2026 IanFengris. GPL-3.0-only with additional terms; see LICENSE and NOTICE. --}}
{{-- AI Assistant page (MC-24): the page only mounts the chat component. --}}
<x-filament-panels::page>
    <style>{!! $this->styles() !!}</style>
    @livewire('minepilot-assistant-chat', ['serverId' => $this->serverId()])
</x-filament-panels::page>
