{{-- MinePilot — AI assistant for Minecraft servers on Pelican Panel. Copyright (C) 2026 IanFengris. GPL-3.0-only with additional terms; see LICENSE and NOTICE. --}}
{{-- Activity dashboard. Include with: @include('minepilot::components.activity-dashboard', ['state' => $conversationState, 'changes' => $changeItems]) --}}
{{-- $state: MinePilot\Conversation\ConversationState; $changes: list<MinePilot\Activity\ChangeItem> from ChangesList::build(). --}}
@inject('dashboardBuilder', 'MinePilot\Activity\ActivityDashboard')
@inject('durations', 'MinePilot\Activity\DurationFormatter')
@php
    $view = $dashboardBuilder->build($state);
    $summaryClass = 'cursor-pointer select-none px-4 py-2 text-sm font-medium text-gray-950 dark:text-white';
    $boxClass = 'rounded-lg border border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-900';
    $mutedClass = 'text-xs text-gray-500 dark:text-gray-400';
    $preClass = 'mt-1 max-h-48 overflow-auto whitespace-pre-wrap break-words rounded bg-gray-50 p-2 text-xs text-gray-700 dark:bg-gray-950 dark:text-gray-300';
@endphp
<section class="space-y-2" aria-label="{{ __('minepilot::activity.dashboard.title') }}">
    <details class="{{ $boxClass }}">
        <summary class="{{ $summaryClass }}">{{ __('minepilot::activity.dashboard.agents') }} <span class="{{ $mutedClass }}">({{ count($view->agents) }})</span></summary>
        <div class="px-4 pb-3">
            @forelse ($view->agents as $node)
                <div class="flex flex-wrap items-center gap-2 py-1 text-sm text-gray-700 dark:text-gray-300" style="padding-left: {{ $node->depth * 1.5 }}rem">
                    <span class="font-medium">{{ $node->label }}</span>
                    <span class="rounded bg-gray-100 px-1.5 py-0.5 text-xs dark:bg-gray-800">{{ $node->status->label() }}</span>
                    <span class="{{ $mutedClass }}">{{ $node->durationMs === null ? __('minepilot::activity.agents.running') : $durations->format($node->durationMs) }}</span>
                    <span class="{{ $mutedClass }}">{{ __('minepilot::activity.agents.events', ['count' => $node->eventCount]) }}</span>
                    @if ($node->failedCount > 0)
                        <span class="text-xs text-danger-600 dark:text-danger-400">{{ __('minepilot::activity.agents.failed', ['count' => $node->failedCount]) }}</span>
                    @endif
                </div>
            @empty
                <p class="{{ $mutedClass }}">{{ __('minepilot::activity.dashboard.empty') }}</p>
            @endforelse
        </div>
    </details>

    <details class="{{ $boxClass }}">
        <summary class="{{ $summaryClass }}">{{ __('minepilot::activity.dashboard.timeline') }} <span class="{{ $mutedClass }}">({{ count($view->timeline) }})</span></summary>
        <ol class="space-y-2 px-4 pb-3">
            @forelse ($view->timeline as $entry)
                <li class="text-sm text-gray-700 dark:text-gray-300">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="{{ $mutedClass }}">{{ $entry->event->startedAt->format('H:i:s') }}</span>
                        <span class="font-medium">{{ $entry->event->title }}</span>
                        <span class="rounded bg-gray-100 px-1.5 py-0.5 text-xs dark:bg-gray-800">{{ $entry->event->type->label() }}</span>
                        <span class="rounded bg-gray-100 px-1.5 py-0.5 text-xs dark:bg-gray-800">{{ $entry->event->status->label() }}</span>
                        <span class="{{ $mutedClass }}">{{ $entry->agentLabel }}</span>
                        @if ($entry->event->durationMs() !== null)
                            <span class="{{ $mutedClass }}">{{ $durations->format($entry->event->durationMs()) }}</span>
                        @endif
                    </div>
                    @if ($entry->event->input !== null && $entry->event->input !== '')
                        <p class="{{ $mutedClass }} mt-1">{{ __('minepilot::activity.timeline.input') }}</p>
                        <pre class="{{ $preClass }}">{{ $entry->event->input }}</pre>
                    @endif
                    @if ($entry->event->output !== null && $entry->event->output !== '')
                        <p class="{{ $mutedClass }} mt-1">{{ __('minepilot::activity.timeline.output') }}</p>
                        <pre class="{{ $preClass }}">{{ $entry->event->output }}</pre>
                    @endif
                </li>
            @empty
                <li class="{{ $mutedClass }}">{{ __('minepilot::activity.dashboard.empty') }}</li>
            @endforelse
        </ol>
    </details>

    <details class="{{ $boxClass }}">
        <summary class="{{ $summaryClass }}">{{ __('minepilot::activity.dashboard.decisions') }} <span class="{{ $mutedClass }}">({{ count($view->decisions) }})</span></summary>
        <ul class="space-y-2 px-4 pb-3">
            @forelse ($view->decisions as $item)
                <li class="text-sm text-gray-700 dark:text-gray-300">
                    <span class="rounded bg-gray-100 px-1.5 py-0.5 text-xs dark:bg-gray-800">{{ $item->source->label() }}</span>
                    @if ($item->context !== null)
                        <span class="{{ $mutedClass }}">{{ __('minepilot::activity.decisions.plan', ['title' => $item->context]) }}</span>
                    @endif
                    <p class="mt-1 whitespace-pre-wrap break-words">{{ $item->text }}</p>
                </li>
            @empty
                <li class="{{ $mutedClass }}">{{ __('minepilot::activity.dashboard.empty') }}</li>
            @endforelse
        </ul>
    </details>

    <details class="{{ $boxClass }}">
        <summary class="{{ $summaryClass }}">{{ __('minepilot::activity.dashboard.files') }} <span class="{{ $mutedClass }}">({{ count($view->files) }})</span></summary>
        <ul class="space-y-1 px-4 pb-3">
            @forelse ($view->files as $file)
                <li class="flex flex-wrap items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                    <code class="break-all">{{ $file->path }}</code>
                    <span class="{{ $mutedClass }}">{{ __('minepilot::activity.files.count', ['count' => $file->count]) }}</span>
                    @if ($file->failedCount > 0)
                        <span class="text-xs text-danger-600 dark:text-danger-400">{{ __('minepilot::activity.files.failed', ['count' => $file->failedCount]) }}</span>
                    @endif
                </li>
            @empty
                <li class="{{ $mutedClass }}">{{ __('minepilot::activity.dashboard.empty') }}</li>
            @endforelse
        </ul>
    </details>

    <details class="{{ $boxClass }}">
        <summary class="{{ $summaryClass }}">{{ __('minepilot::activity.dashboard.changes') }} <span class="{{ $mutedClass }}">({{ count($changes) }})</span></summary>
        <div class="space-y-3 px-4 pb-3">
            @forelse ($changes as $change)
                <div class="text-sm text-gray-700 dark:text-gray-300">
                    <p class="font-medium">{{ $change->summary }}</p>
                    <p class="{{ $mutedClass }}">{{ $change->stepLabel }} · {{ $change->at->format('Y-m-d H:i:s') }}@if ($change->path !== null) · <code class="break-all">{{ $change->path }}</code>@endif</p>
                    @include('minepilot::components.diff', ['diff' => $change->diff, 'note' => $change->note])
                </div>
            @empty
                <p class="{{ $mutedClass }}">{{ __('minepilot::activity.dashboard.empty') }}</p>
            @endforelse
        </div>
    </details>

    <details class="{{ $boxClass }}">
        <summary class="{{ $summaryClass }}">{{ __('minepilot::activity.dashboard.usage') }} <span class="{{ $mutedClass }}">({{ number_format($view->usage->total->total()) }})</span></summary>
        <div class="overflow-x-auto px-4 pb-3">
            <p class="{{ $mutedClass }} mb-2">{{ __('minepilot::activity.usage.info') }}</p>
            @if ($view->usage->rows === [])
                <p class="{{ $mutedClass }}">{{ __('minepilot::activity.dashboard.empty') }}</p>
            @else
                <table class="w-full text-left text-sm text-gray-700 dark:text-gray-300">
                    <thead>
                        <tr class="{{ $mutedClass }}">
                            <th scope="col" class="py-1 pr-4 font-medium">{{ __('minepilot::activity.usage.agent') }}</th>
                            <th scope="col" class="py-1 pr-4 font-medium">{{ __('minepilot::activity.usage.input') }}</th>
                            <th scope="col" class="py-1 pr-4 font-medium">{{ __('minepilot::activity.usage.output') }}</th>
                            <th scope="col" class="py-1 font-medium">{{ __('minepilot::activity.usage.total') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($view->usage->rows as $row)
                            <tr>
                                <th scope="row" class="py-1 pr-4 font-normal">{{ $row->label }}</th>
                                <td class="py-1 pr-4">{{ number_format($row->usage->inputTokens) }}</td>
                                <td class="py-1 pr-4">{{ number_format($row->usage->outputTokens) }}</td>
                                <td class="py-1">{{ number_format($row->usage->total()) }}</td>
                            </tr>
                        @endforeach
                        <tr class="font-medium">
                            <th scope="row" class="py-1 pr-4">{{ __('minepilot::activity.usage.total') }}</th>
                            <td class="py-1 pr-4">{{ number_format($view->usage->total->inputTokens) }}</td>
                            <td class="py-1 pr-4">{{ number_format($view->usage->total->outputTokens) }}</td>
                            <td class="py-1">{{ number_format($view->usage->total->total()) }}</td>
                        </tr>
                    </tbody>
                </table>
            @endif
        </div>
    </details>
</section>
