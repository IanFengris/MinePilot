{{-- MinePilot — AI assistant for Minecraft servers on Pelican Panel. Copyright (C) 2026 IanFengris. GPL-3.0-only with additional terms; see LICENSE and NOTICE. --}}
{{-- Composer. Files can be chosen, dropped or pasted; the script posts them to the attachment endpoint. --}}
<div class="mp-composer" data-mp-composer data-upload-url="{{ $uploadUrl }}" data-csrf="{{ csrf_token() }}">
    <p class="mp-composer__drop">{{ __('minepilot::assistant.composer.drop_hint') }}</p>

    @if ($uploadIds !== [])
        <ul class="mp-row" aria-label="{{ __('minepilot::assistant.composer.attachments') }}">
            @foreach ($uploadIds as $id)
                <li class="mp-chip" wire:key="upload-{{ $id }}">
                    <span>{{ $uploadNames[$id] ?? $id }}</span>
                    <x-filament::icon-button icon="tabler-x" size="sm" color="gray" wire:click="removeUpload('{{ $id }}')" :label="__('minepilot::assistant.buttons.remove_attachment')" />
                </li>
            @endforeach
        </ul>
    @endif

    <x-filament::input.wrapper>
        <textarea
            class="fi-input mp-textarea"
            rows="3"
            wire:model="draft"
            maxlength="{{ config('minepilot.chat_message_max_chars') }}"
            aria-label="{{ __('minepilot::assistant.composer.label') }}"
            placeholder="{{ __('minepilot::assistant.composer.placeholder') }}"
            x-on:keydown.enter="if (! $event.shiftKey && ! $event.isComposing) { $event.preventDefault(); $wire.send() }"
        ></textarea>
    </x-filament::input.wrapper>

    @if (! $page->hasConnection)
        <p class="mp-muted">{{ __('minepilot::assistant.composer.no_connection') }}</p>
    @elseif ($page->busy())
        <p class="mp-muted">{{ __('minepilot::assistant.composer.busy') }}</p>
    @endif
    <p class="mp-muted mp-composer__uploading" role="status">{{ __('minepilot::assistant.composer.uploading') }}</p>

    <div class="mp-row">
        <label class="mp-file">
            <span class="fi-btn mp-file__button">{{ __('minepilot::assistant.buttons.attach') }}</span>
            <input type="file" multiple data-mp-file class="mp-file__input">
        </label>
        <x-filament::button size="sm" color="gray" wire:click="openPicker">{{ __('minepilot::assistant.buttons.pick_file') }}</x-filament::button>
        <x-filament::button size="sm" color="gray" wire:click="showPreview">{{ __('minepilot::assistant.buttons.preview') }}</x-filament::button>
        <x-filament::button class="mp-composer__send" wire:click="send" :disabled="! $page->canSend()">{{ __('minepilot::assistant.buttons.send') }}</x-filament::button>
    </div>
</div>
