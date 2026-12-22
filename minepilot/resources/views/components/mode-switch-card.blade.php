{{-- MinePilot — AI assistant for Minecraft servers on Pelican Panel. Copyright (C) 2026 IanFengris. GPL-3.0-only with additional terms; see LICENSE and NOTICE. --}}
{{-- Offer to switch to Agent mode. $pending: PendingInteraction(mode_switch), $ref: ConversationRef --}}
@php($reason = (string) ($pending->payload[\MinePilot\Tools\Flow\RequestModeSwitchTool::PAYLOAD_REASON] ?? ''))
<x-filament::section compact :heading="__('minepilot::assistant.mode_switch.title')">
    <div class="mp-stack">
        <p>{{ __('minepilot::assistant.mode_switch.body', ['mode' => \MinePilot\Enums\ChatMode::Agent->label()]) }}</p>
        @if ($reason !== '')
            <p><span class="mp-muted">{{ __('minepilot::assistant.mode_switch.reason') }}</span> {{ $reason }}</p>
        @endif
        <div class="mp-row">
            <x-filament::button wire:click="answerModeSwitch({{ \Illuminate\Support\Js::from($pending->id) }}, true, {{ \Illuminate\Support\Js::from($ref->conversationId) }}, {{ \Illuminate\Support\Js::from($ref->runId) }})">
                {{ __('minepilot::assistant.mode_switch.accept') }}
            </x-filament::button>
            <x-filament::button color="gray" wire:click="answerModeSwitch({{ \Illuminate\Support\Js::from($pending->id) }}, false, {{ \Illuminate\Support\Js::from($ref->conversationId) }}, {{ \Illuminate\Support\Js::from($ref->runId) }})">
                {{ __('minepilot::assistant.mode_switch.stay') }}
            </x-filament::button>
        </div>
    </div>
</x-filament::section>
