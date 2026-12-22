{{-- MinePilot — AI assistant for Minecraft servers on Pelican Panel. Copyright (C) 2026 IanFengris. GPL-3.0-only with additional terms; see LICENSE and NOTICE. --}}
{{-- The user's "do not touch" list. Shows every stored exclusion, also those a plan added. --}}
<details class="mp-box">
    <summary class="mp-box__summary">{{ __('minepilot::assistant.exclusions.title') }} <span class="mp-muted">({{ count($page->state->exclusions) }})</span></summary>
    <div class="mp-box__body">
        <p class="mp-muted">{{ __('minepilot::assistant.exclusions.help') }}</p>
        <ul>
            @forelse ($page->state->exclusions as $exclusion)
                <li class="mp-exclusion mp-small" wire:key="exclusion-{{ md5($exclusion) }}">
                    <code class="mp-break">{{ $exclusion }}</code>
                    <x-filament::icon-button icon="tabler-x" size="sm" color="gray" wire:click="removeExclusion({{ \Illuminate\Support\Js::from($exclusion) }}, {{ \Illuminate\Support\Js::from($page->state->id) }}, {{ \Illuminate\Support\Js::from($page->state->runId) }})" :label="__('minepilot::assistant.exclusions.remove')" />
                </li>
            @empty
                <li class="mp-muted">{{ __('minepilot::assistant.exclusions.empty') }}</li>
            @endforelse
        </ul>
        <form class="mp-row" wire:submit="addExclusion({{ \Illuminate\Support\Js::from($page->state->id) }}, {{ \Illuminate\Support\Js::from($page->state->runId) }})">
            <x-filament::input.wrapper>
                <x-filament::input type="text" wire:model="exclusionDraft" maxlength="{{ config('minepilot.plan_text_max_length') }}" aria-label="{{ __('minepilot::assistant.exclusions.label') }}" />
            </x-filament::input.wrapper>
            <x-filament::button size="sm" type="submit">{{ __('minepilot::assistant.exclusions.add') }}</x-filament::button>
            @if ($page->state->exclusions !== [])
                <x-filament::button size="sm" color="gray" type="button" wire:click="clearExclusions({{ \Illuminate\Support\Js::from($page->state->id) }}, {{ \Illuminate\Support\Js::from($page->state->runId) }})" wire:confirm="{{ __('minepilot::assistant.exclusions.clear_confirm') }}">
                    {{ __('minepilot::assistant.exclusions.clear') }}
                </x-filament::button>
            @endif
        </form>
    </div>
</details>
