{{--
    MinePilot — AI assistant for Minecraft servers on Pelican Panel.
    Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
    terms; see LICENSE and NOTICE in the project root.

    Status pill. Livewire needs exactly one root element, and it must stay in the page while idle so the poll keeps running.
--}}
<div class="minepilot-status-pill" wire:poll.{{ $pollSeconds }}s>
    @if ($url !== null)
        <a href="{{ $url }}"
           class="inline-flex items-center gap-2 rounded-full px-3 py-1 text-sm font-medium ring-1
                  {{ $failed ? 'bg-danger-50 text-danger-700 ring-danger-300' : ($waiting ? 'bg-warning-50 text-warning-700 ring-warning-300' : 'bg-primary-50 text-primary-700 ring-primary-300') }}">
            {{ $text }}
        </a>
    @endif
</div>
