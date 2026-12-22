{{--
    MinePilot — AI assistant for Minecraft servers on Pelican Panel.
    Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
    terms; see LICENSE and NOTICE in the project root.

    Status pill. Livewire needs exactly one root element, and it must stay in the page while idle so the poll keeps running.
--}}
<div class="minepilot-status-pill" role="status" wire:poll.{{ $pollSeconds }}s>
    @if ($url !== null)
        <a href="{{ $url }}" class="mp-pill mp-pill--{{ $failed ? 'failed' : ($waiting ? 'waiting' : 'working') }}">{{ $text }}</a>
    @endif
</div>
