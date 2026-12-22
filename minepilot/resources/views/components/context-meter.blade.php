{{-- MinePilot — AI assistant for Minecraft servers on Pelican Panel. Copyright (C) 2026 IanFengris. GPL-3.0-only with additional terms; see LICENSE and NOTICE. --}}
{{-- Context meter. Include with: @include('minepilot::components.context-meter', ['ratio' => $r, 'used' => $u, 'window' => $w]) --}}
@php
    $status = \MinePilot\Conversation\ContextMeterData::statusFor((float) $ratio);
    $percent = (int) round(min((float) $ratio, 1.0) * 100);
@endphp
<div class="mp-meter" title="{{ __('minepilot::compaction.meter.usage', ['used' => $used, 'window' => $window, 'percent' => $percent]) }}">
    <span class="mp-muted">{{ __('minepilot::compaction.meter.label') }}: {{ __('minepilot::compaction.meter.status.'.$status) }}</span>
    <div class="mp-meter__track" role="progressbar" aria-label="{{ __('minepilot::compaction.meter.label') }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent }}">
        <div class="mp-meter__bar mp-meter__bar--{{ $status }}" style="width: {{ $percent }}%"></div>
    </div>
</div>
