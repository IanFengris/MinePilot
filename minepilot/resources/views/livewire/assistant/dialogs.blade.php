{{-- MinePilot — AI assistant for Minecraft servers on Pelican Panel. Copyright (C) 2026 IanFengris. GPL-3.0-only with additional terms; see LICENSE and NOTICE. --}}
{{-- The three dialogs: summary (read-only), server file picker and shared data preview. --}}
@if ($summaryOpen || $previewOpen || $pickerOpen)
    <div class="mp-modal" role="dialog" aria-modal="true" aria-labelledby="mp-dialog-title" x-data x-on:keydown.escape.window="$wire.closeDialogs()">
        <div class="mp-modal__panel" x-trap.noscroll="true">
            @if ($summaryOpen)
                <h2 class="mp-title" id="mp-dialog-title">{{ __('minepilot::assistant.summary.title') }}</h2>
                @if ($page->state->summary === null)
                    <p class="mp-muted">{{ __('minepilot::assistant.summary.empty') }}</p>
                @else
                    <p class="mp-muted">{{ __('minepilot::assistant.summary.note') }}</p>
                    <div class="mp-pre">{{ $page->state->summary }}</div>
                @endif
            @elseif ($previewOpen)
                <h2 class="mp-title" id="mp-dialog-title">{{ __('minepilot::assistant.preview.title') }}</h2>
                @include('minepilot::components.shared-data-preview', ['items' => $previewItems])
            @else
                <h2 class="mp-title" id="mp-dialog-title">{{ __('minepilot::assistant.picker.title') }}</h2>
                <p class="mp-muted">{{ $pickerPath === '' ? __('minepilot::assistant.picker.root') : $pickerPath }}</p>
                @if ($pickerPath !== '')
                    <button type="button" class="mp-entry" wire:click="browse(@js($pickerParent))">{{ __('minepilot::assistant.picker.up') }}</button>
                @endif
                @if ($pickerEntries === null)
                    <p class="mp-muted">{{ __('minepilot::assistant.picker.error') }}</p>
                @else
                    @forelse ($pickerEntries as $entry)
                        @if ($entry->isDir)
                            <button type="button" class="mp-entry" wire:key="entry-{{ $entry->path }}" wire:click="browse(@js($entry->path))">
                                <x-filament::icon icon="tabler-folder" class="mp-icon" /> {{ $entry->name }}
                            </button>
                        @else
                            <button type="button" class="mp-entry" wire:key="entry-{{ $entry->path }}" wire:click="pickFile(@js($entry->path))">
                                <x-filament::icon icon="tabler-file" class="mp-icon" /> {{ $entry->name }}
                                <span class="mp-muted">{{ __('minepilot::assistant.picker.size', ['size' => number_format($entry->size)]) }}</span>
                            </button>
                        @endif
                    @empty
                        <p class="mp-muted">{{ __('minepilot::assistant.picker.empty') }}</p>
                    @endforelse
                @endif
            @endif

            <div class="mp-row">
                <x-filament::button color="gray" wire:click="closeDialogs">{{ __('minepilot::assistant.buttons.close') }}</x-filament::button>
            </div>
        </div>
    </div>
@endif
