{{-- MinePilot — AI assistant for Minecraft servers on Pelican Panel. Copyright (C) 2026 IanFengris. GPL-3.0-only with additional terms; see LICENSE and NOTICE. --}}
{{-- Small token line under an assistant message. Include with: @include('minepilot::components.message-usage', ['message' => $storedMessage]) --}}
@if ($message->usage !== null)
    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
        {{ __('minepilot::activity.usage.message', ['input' => number_format($message->usage->inputTokens), 'output' => number_format($message->usage->outputTokens)]) }}
    </p>
@endif
