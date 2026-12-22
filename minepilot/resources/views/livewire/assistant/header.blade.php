{{-- MinePilot — AI assistant for Minecraft servers on Pelican Panel. Copyright (C) 2026 IanFengris. GPL-3.0-only with additional terms; see LICENSE and NOTICE. --}}
{{-- Header bar: model, mode, context meter and conversation buttons. --}}
<div class="mp-header">
    <label class="mp-field">
        <span class="mp-muted">{{ __('minepilot::assistant.header.model') }}</span>
        <x-filament::input.wrapper>
            <x-filament::input.select wire:change="setModel($event.target.value)">
                <option value="{{ \MinePilot\Agents\ModelResolver::AUTO }}">{{ __('minepilot::assistant.header.model_auto') }}</option>
                @foreach ($page->models as $id => $label)
                    <option value="{{ $id }}" @selected($page->state->modelSelection === $id)>{{ $label }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
    </label>

    <div class="mp-field">
        <span class="mp-muted">{{ __('minepilot::assistant.header.mode') }}</span>
        <div class="mp-row" role="group" aria-label="{{ __('minepilot::assistant.header.mode') }}">
            @foreach (\MinePilot\Enums\ChatMode::cases() as $mode)
                <x-filament::button
                    size="sm"
                    :color="$page->state->mode === $mode ? 'primary' : 'gray'"
                    :title="__('minepilot::assistant.header.mode_hint_'.$mode->value)"
                    aria-pressed="{{ $page->state->mode === $mode ? 'true' : 'false' }}"
                    wire:click="setMode('{{ $mode->value }}')"
                >{{ $mode->label() }}</x-filament::button>
            @endforeach
        </div>
    </div>

    @if ($page->meter !== null)
        @include('minepilot::components.context-meter', ['ratio' => $page->meter->ratio, 'used' => $page->meter->used, 'window' => $page->meter->window])
    @endif

    <div class="mp-row mp-header__actions">
        <x-filament::button size="sm" color="gray" wire:click="toggleDashboard" aria-expanded="{{ $dashboardOpen ? 'true' : 'false' }}">
            {{ $dashboardOpen ? __('minepilot::assistant.buttons.dashboard_hide') : __('minepilot::assistant.buttons.dashboard_show') }}
        </x-filament::button>
        <x-filament::button size="sm" color="gray" wire:click="compactNow" :disabled="! $page->canSend()">
            <x-filament::loading-indicator class="mp-icon" wire:loading wire:target="compactNow" />
            {{ __('minepilot::assistant.buttons.compact') }}
        </x-filament::button>
        <x-filament::button size="sm" color="gray" wire:click="showSummary">
            {{ __('minepilot::assistant.buttons.summary') }}
        </x-filament::button>
        <x-filament::button size="sm" color="gray" wire:click="newConversation" wire:confirm="{{ __('minepilot::assistant.buttons.new_conversation_confirm') }}">
            {{ __('minepilot::assistant.buttons.new_conversation') }}
        </x-filament::button>
        @if ($page->canStop())
            <x-filament::button size="sm" color="danger" wire:click="stop">
                {{ __('minepilot::assistant.buttons.stop') }}
            </x-filament::button>
        @endif
    </div>
</div>
