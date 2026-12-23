{{-- MinePilot — AI assistant for Minecraft servers on Pelican Panel. Copyright (C) 2026 IanFengris. GPL-3.0-only with additional terms; see LICENSE and NOTICE. --}}
{{-- A plan waiting for approval. $plan: Plan, $ref: ConversationRef, $mode: ChatMode. Diffs are for the approver only. --}}
@php
    $levels = \MinePilot\Enums\RiskLevel::cases();
    $highest = $levels[max([0, ...array_map(static fn ($step) => array_search($step->risk, $levels, true), $plan->steps)])];
    $colors = ['low' => 'gray', 'medium' => 'warning', 'high' => 'danger'];
    $visible = \MinePilot\Support\VisibleText::of(...);
    $approvable = $mode->canPropose() && $plan->status->isOpen();
@endphp
<x-filament::section compact :heading="__('minepilot::assistant.plan.heading', ['title' => $visible($plan->title)])">
    <div class="mp-stack">
        <p class="mp-row">
            <span class="mp-muted">{{ __('minepilot::assistant.plan.risk') }}</span>
            <x-filament::badge :color="$colors[$highest->value]">{{ $highest->label() }}</x-filament::badge>
        </p>

        @if ($plan->reviewerNotes !== [])
            <div class="mp-banner mp-banner--warning">
                <div>
                    <strong>{{ __('minepilot::assistant.plan.reviewer_notes') }}</strong>
                    <ul>
                        @foreach ($plan->reviewerNotes as $note)
                            <li>{{ $visible($note) }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        <p class="mp-muted">{{ __('minepilot::assistant.plan.steps') }}</p>
        <ol class="mp-stack">
            @forelse ($plan->steps as $step)
                <li class="mp-step">
                    <div class="mp-row">
                        <span class="mp-muted">{{ __('minepilot::assistant.plan.step', ['index' => $loop->iteration]) }}</span>
                        <strong>{{ $step->type->label() }}</strong>
                        <x-filament::badge :color="$colors[$step->risk->value]">{{ $step->risk->label() }}</x-filament::badge>
                    </div>
                    <p>{{ $visible($step->reason) }}</p>
                    @if ($step->preview !== null)
                        <p class="mp-muted mp-text">{{ $visible($step->preview->summary) }}</p>
                        @if ($step->preview->diff !== null)
                            <details>
                                <summary>{{ __('minepilot::assistant.plan.diff') }}</summary>
                                @include('minepilot::components.diff', ['diff' => $step->preview->diff, 'note' => null])
                            </details>
                        @endif
                    @endif
                </li>
            @empty
                <li class="mp-muted">{{ __('minepilot::assistant.plan.no_steps') }}</li>
            @endforelse
        </ol>

        @if ($plan->exclusions !== [])
            <p><span class="mp-muted">{{ __('minepilot::assistant.plan.exclusions') }}</span> {{ implode(', ', $plan->exclusions) }}</p>
        @endif

        <p class="mp-muted">{{ $approvable ? __('minepilot::assistant.plan.hint') : __('minepilot::assistant.plan.ask_mode') }}</p>
        <div class="mp-row">
            <x-filament::button :disabled="! $approvable" wire:click="approvePlan({{ \Illuminate\Support\Js::from($plan->id) }}, {{ \Illuminate\Support\Js::from($plan->hash) }}, {{ \Illuminate\Support\Js::from($ref->conversationId) }}, {{ \Illuminate\Support\Js::from($ref->runId) }})">
                {{ __('minepilot::chat.buttons.approve') }}
            </x-filament::button>
            <x-filament::button color="gray" wire:click="rejectPlan({{ \Illuminate\Support\Js::from($plan->id) }}, {{ \Illuminate\Support\Js::from($ref->conversationId) }}, {{ \Illuminate\Support\Js::from($ref->runId) }})">
                {{ __('minepilot::chat.buttons.reject') }}
            </x-filament::button>
        </div>
    </div>
</x-filament::section>
