{{-- MinePilot — AI assistant for Minecraft servers on Pelican Panel. Copyright (C) 2026 IanFengris. GPL-3.0-only with additional terms; see LICENSE and NOTICE. --}}
{{-- AI Connections page (MC-03). Shows masked hints only; credentials never reach this view. --}}
<x-filament-panels::page>
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($this->getCards() as $card)
            @php
                $provider = $card->provider;
                $args = ['provider' => $provider->value];
                $connected = $card->status !== \MinePilot\Connections\ConnectionStatus::NotConnected;
                $isChatGpt = $provider === \MinePilot\Enums\ProviderType::ChatGptPlan;
            @endphp
            <x-filament::section :heading="$provider->label()" :description="__('minepilot::connections.providers.' . $provider->value . '.description')">
                <x-slot name="afterHeader">
                    <x-filament::badge :color="match ($card->status) {
                        \MinePilot\Connections\ConnectionStatus::Connected => 'success',
                        \MinePilot\Connections\ConnectionStatus::Error => 'danger',
                        default => 'gray',
                    }">
                        {{ $card->status->label() }}
                    </x-filament::badge>
                </x-slot>

                @if ($connected)
                    <p class="text-sm">
                        @if ($isChatGpt)
                            {{ __('minepilot::connections.chatgpt.connected_as', ['email' => $card->hint ?? '']) }}
                        @elseif ($card->hint)
                            {{ $card->hint }}
                        @endif
                        @if ($card->baseUrl) {{ $card->baseUrl }} @endif
                    </p>
                    @if ($card->isDefault)
                        <x-filament::badge color="primary">{{ __('minepilot::connections.badges.default') }}</x-filament::badge>
                    @endif
                    @if ($card->defaultModel)
                        <p class="text-sm text-gray-500">{{ __('minepilot::connections.fields.default_model') }}: {{ $card->defaultModel }}</p>
                    @endif
                @endif

                @if ($card->needsReauth)
                    <p class="mt-2 text-sm text-danger-600">{{ __('minepilot::connections.reauth') }}</p>
                @endif

                @if ($provider === \MinePilot\Enums\ProviderType::Anthropic)
                    <p class="mt-2 text-sm text-gray-500">{{ __('minepilot::connections.providers.anthropic.hint') }}</p>
                @endif

                <div class="mt-4 flex flex-wrap gap-2">
                    @if (! $connected || $card->status === \MinePilot\Connections\ConnectionStatus::Error)
                        @if ($isChatGpt)
                            <x-filament::button size="sm" wire:click="mountAction('chatgptSignIn')">{{ __('minepilot::connections.chatgpt.sign_in') }}</x-filament::button>
                        @else
                            <x-filament::button size="sm" wire:click="mountAction('connect', @js($args))">{{ __('minepilot::connections.buttons.connect') }}</x-filament::button>
                        @endif
                    @endif
                    @if ($connected)
                        <x-filament::button size="sm" color="gray" wire:click="mountAction('test', @js($args))">{{ __('minepilot::connections.buttons.test') }}</x-filament::button>
                        <x-filament::button size="sm" color="gray" wire:click="mountAction('setDefault', @js($args))">{{ __('minepilot::connections.buttons.set_default') }}</x-filament::button>
                        <x-filament::button size="sm" color="danger" wire:click="mountAction('disconnect', @js($args))">{{ __('minepilot::connections.buttons.disconnect') }}</x-filament::button>
                    @endif
                </div>
            </x-filament::section>
        @endforeach
    </div>
</x-filament-panels::page>
