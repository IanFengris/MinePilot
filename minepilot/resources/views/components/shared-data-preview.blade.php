{{-- MinePilot — AI assistant for Minecraft servers on Pelican Panel. Copyright (C) 2026 IanFengris. GPL-3.0-only with additional terms; see LICENSE and NOTICE. --}}
{{-- What the AI receives from the attachments. $items: list of {name, kind, text?, note?} --}}
@if ($items === [])
    <p class="mp-muted">{{ __('minepilot::assistant.preview.empty') }}</p>
@else
    <p class="mp-muted">{{ __('minepilot::assistant.preview.intro') }}</p>
    @foreach ($items as $item)
        <div class="mp-step">
            <strong>{{ $item['name'] }}</strong>
            <span class="mp-muted">{{ __('minepilot::assistant.preview.kind', ['kind' => __('minepilot::attachments.kinds.'.$item['kind'])]) }}</span>
            @if (isset($item['note']))
                <p class="mp-muted">{{ $item['note'] }}</p>
            @endif
            @if (isset($item['text']))
                <div class="mp-pre">{{ $item['text'] }}</div>
            @endif
        </div>
    @endforeach
@endif
