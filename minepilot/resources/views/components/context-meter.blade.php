{{-- MinePilot — AI assistant for Minecraft servers on Pelican Panel. Copyright (C) 2026 IanFengris. GPL-3.0-only with additional terms; see LICENSE and NOTICE. --}}
{{-- Context meter. Include with: @include('minepilot::components.context-meter', ['ratio' => $r, 'used' => $u, 'window' => $w]) --}}
@php
    $status = \MinePilot\Conversation\ContextMeterData::statusFor((float) $ratio);
    $percent = (int) round(min((float) $ratio, 1.0) * 100);
    $bar = match ($status) {
        \MinePilot\Conversation\ContextMeterData::STATUS_NEAR => 'bg-danger-500',
        \MinePilot\Conversation\ContextMeterData::STATUS_WARN => 'bg-warning-500',
        default => 'bg-success-500',
    };
@endphp
<div class="flex min-w-32 flex-col gap-1" title="{{ __('minepilot::compaction.meter.usage', ['used' => $used, 'window' => $window, 'percent' => $percent]) }}">
    <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('minepilot::compaction.meter.label') }}: {{ __('minepilot::compaction.meter.status.'.$status) }}</span>
    <div class="h-2 w-full overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent }}">
        <div class="h-2 {{ $bar }}" style="width: {{ $percent }}%"></div>
    </div>
</div>
