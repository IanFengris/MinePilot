{{-- MinePilot — AI assistant for Minecraft servers on Pelican Panel. Copyright (C) 2026 IanFengris. GPL-3.0-only with additional terms; see LICENSE and NOTICE. --}}
{{-- "May I read these files?" $pending: PendingInteraction(read_request), $ref: ConversationRef --}}
@php
    $paths = array_values(array_filter((array) ($pending->payload['paths'] ?? []), 'is_string'));
    $wholeServer = in_array('', $paths, true);
    $reason = (string) ($pending->payload['reason'] ?? '');
@endphp
<x-filament::section compact :heading="__('minepilot::assistant.read.title')">
    <div class="mp-stack">
        @if ($reason !== '')
            <p><span class="mp-muted">{{ __('minepilot::assistant.read.reason') }}</span> {{ $reason }}</p>
        @endif
        <p class="mp-muted">{{ __('minepilot::assistant.read.paths') }}</p>
        <ul>
            @foreach ($paths as $path)
                <li><code>{{ $path === '' ? __('minepilot::assistant.read.whole_server') : $path }}</code></li>
            @endforeach
        </ul>
        @if ($wholeServer)
            <p class="mp-warning">{{ __('minepilot::assistant.read.whole_server_warning') }}</p>
        @endif
        <div class="mp-row">
            <x-filament::button
                wire:click="answerRead({{ \Illuminate\Support\Js::from($pending->id) }}, true, {{ \Illuminate\Support\Js::from($ref->conversationId) }}, {{ \Illuminate\Support\Js::from($ref->runId) }})"
                :wire:confirm="$wholeServer ? __('minepilot::assistant.read.confirm_whole_server') : null"
            >{{ __('minepilot::chat.buttons.allow') }}</x-filament::button>
            <x-filament::button color="gray" wire:click="answerRead({{ \Illuminate\Support\Js::from($pending->id) }}, false, {{ \Illuminate\Support\Js::from($ref->conversationId) }}, {{ \Illuminate\Support\Js::from($ref->runId) }})">
                {{ __('minepilot::chat.buttons.deny') }}
            </x-filament::button>
        </div>
    </div>
</x-filament::section>
