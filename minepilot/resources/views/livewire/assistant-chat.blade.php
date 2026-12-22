{{-- MinePilot — AI assistant for Minecraft servers on Pelican Panel. Copyright (C) 2026 IanFengris. GPL-3.0-only with additional terms; see LICENSE and NOTICE. --}}
{{-- The chat. $page: AssistantView. Polls only while a job may be writing. Livewire needs one root element. --}}
<div class="mp-chat" @if ($page->busy()) wire:poll.{{ $pollMs }}ms @endif>
    @foreach ($page->banners as $banner)
        @include('minepilot::components.banner', ['banner' => $banner])
    @endforeach

    @if ($page->state !== null)
        @include('minepilot::livewire.assistant.header')
        @include('minepilot::livewire.assistant.exclusions')

        @if ($dashboardOpen)
            @include('minepilot::components.activity-dashboard', ['changes' => $changes])
        @endif

        <div class="mp-messages" role="log" aria-label="{{ __('minepilot::assistant.messages.list_label') }}" data-mp-count="{{ count($page->messages) }}:{{ $page->pending()?->id }}">
            @forelse ($page->messages as $message)
                <div wire:key="message-{{ $message->id }}">
                    @include('minepilot::components.message', ['message' => $message])
                </div>
            @empty
                @if ($page->pending() === null)
                    <p class="mp-muted">{{ __('minepilot::assistant.messages.empty') }}</p>
                @endif
            @endforelse

            @if ($page->pending() !== null)
                <div wire:key="pending-{{ $page->pending()->id }}">
                    @switch($page->pending()->type)
                        @case(\MinePilot\Enums\PendingType::ReadRequest)
                            @include('minepilot::components.read-request-card', ['pending' => $page->pending(), 'ref' => $page->ref()])
                            @break
                        @case(\MinePilot\Enums\PendingType::ModeSwitch)
                            @include('minepilot::components.mode-switch-card', ['pending' => $page->pending(), 'ref' => $page->ref()])
                            @break
                        @case(\MinePilot\Enums\PendingType::Plan)
                            @if ($page->pendingPlan() !== null)
                                @include('minepilot::components.plan-card', ['plan' => $page->pendingPlan(), 'ref' => $page->ref(), 'mode' => $page->state->mode])
                            @endif
                            @break
                    @endswitch
                </div>
            @endif

            @if ($page->busy())
                <p class="mp-muted mp-row" role="status">
                    <x-filament::loading-indicator class="mp-icon" />
                    {{ $page->state->runStatus->label() }}
                </p>
            @endif
        </div>

        @include('minepilot::livewire.assistant.composer')
        @include('minepilot::livewire.assistant.dialogs')
    @endif

    @include('minepilot::livewire.assistant.script')
</div>
