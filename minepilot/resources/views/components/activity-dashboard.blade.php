{{-- MinePilot — AI assistant for Minecraft servers on Pelican Panel. Copyright (C) 2026 IanFengris. GPL-3.0-only with additional terms; see LICENSE and NOTICE. --}}
{{-- Activity dashboard. $dashboard: ActivityView, $durations: DurationFormatter, $timezone: the viewer's time zone, --}}
{{-- $changes: list<MinePilot\Activity\ChangeItem> from ChangesList::build(). --}}
<section class="mp-stack" aria-label="{{ __('minepilot::activity.dashboard.title') }}">
    <details class="mp-box">
        <summary class="mp-box__summary">{{ __('minepilot::activity.dashboard.agents') }} <span class="mp-muted">({{ count($dashboard->agents) }})</span></summary>
        <div class="mp-box__body">
            @forelse ($dashboard->agents as $node)
                <div class="mp-row mp-small" style="padding-left: {{ $node->depth * 1.5 }}rem">
                    <span class="mp-strong">{{ $node->label }}</span>
                    <span class="mp-tag">{{ $node->status->label() }}</span>
                    <span class="mp-muted">{{ $node->durationMs === null ? __('minepilot::activity.agents.running') : $durations->format($node->durationMs) }}</span>
                    <span class="mp-muted">{{ __('minepilot::activity.agents.events', ['count' => $node->eventCount]) }}</span>
                    @if ($node->failedCount > 0)
                        <span class="mp-warning">{{ __('minepilot::activity.agents.failed', ['count' => $node->failedCount]) }}</span>
                    @endif
                </div>
            @empty
                <p class="mp-muted">{{ __('minepilot::activity.dashboard.empty') }}</p>
            @endforelse
        </div>
    </details>

    <details class="mp-box">
        <summary class="mp-box__summary">{{ __('minepilot::activity.dashboard.timeline') }} <span class="mp-muted">({{ count($dashboard->timeline) }})</span></summary>
        <ol class="mp-box__body">
            @forelse ($dashboard->timeline as $entry)
                <li class="mp-small">
                    <div class="mp-row">
                        <span class="mp-muted">{{ $entry->event->startedAt->setTimezone($timezone)->format('H:i:s') }}</span>
                        <span class="mp-strong">{{ $entry->event->title }}</span>
                        <span class="mp-tag">{{ $entry->event->type->label() }}</span>
                        <span class="mp-tag">{{ $entry->event->status->label() }}</span>
                        <span class="mp-muted">{{ $entry->agentLabel }}</span>
                        @if ($entry->event->durationMs() !== null)
                            <span class="mp-muted">{{ $durations->format($entry->event->durationMs()) }}</span>
                        @endif
                    </div>
                    @if ($entry->event->input !== null && $entry->event->input !== '')
                        <p class="mp-muted">{{ __('minepilot::activity.timeline.input') }}</p>
                        <pre class="mp-pre mp-pre--box">{{ $entry->event->input }}</pre>
                    @endif
                    @if ($entry->event->output !== null && $entry->event->output !== '')
                        <p class="mp-muted">{{ __('minepilot::activity.timeline.output') }}</p>
                        <pre class="mp-pre mp-pre--box">{{ $entry->event->output }}</pre>
                    @endif
                </li>
            @empty
                <li class="mp-muted">{{ __('minepilot::activity.dashboard.empty') }}</li>
            @endforelse
        </ol>
    </details>

    <details class="mp-box">
        <summary class="mp-box__summary">{{ __('minepilot::activity.dashboard.decisions') }} <span class="mp-muted">({{ count($dashboard->decisions) }})</span></summary>
        <ul class="mp-box__body">
            @forelse ($dashboard->decisions as $item)
                <li class="mp-small">
                    <span class="mp-tag">{{ $item->source->label() }}</span>
                    @if ($item->context !== null)
                        <span class="mp-muted">{{ __('minepilot::activity.decisions.plan', ['title' => $item->context]) }}</span>
                    @endif
                    <p class="mp-text">{{ $item->text }}</p>
                </li>
            @empty
                <li class="mp-muted">{{ __('minepilot::activity.dashboard.empty') }}</li>
            @endforelse
        </ul>
    </details>

    <details class="mp-box">
        <summary class="mp-box__summary">{{ __('minepilot::activity.dashboard.files') }} <span class="mp-muted">({{ count($dashboard->files) }})</span></summary>
        <ul class="mp-box__body">
            @forelse ($dashboard->files as $file)
                <li class="mp-row mp-small">
                    <code class="mp-break">{{ $file->path }}</code>
                    <span class="mp-muted">{{ __('minepilot::activity.files.count', ['count' => $file->count]) }}</span>
                    @if ($file->failedCount > 0)
                        <span class="mp-warning">{{ __('minepilot::activity.files.failed', ['count' => $file->failedCount]) }}</span>
                    @endif
                </li>
            @empty
                <li class="mp-muted">{{ __('minepilot::activity.dashboard.empty') }}</li>
            @endforelse
        </ul>
    </details>

    <details class="mp-box">
        <summary class="mp-box__summary">{{ __('minepilot::activity.dashboard.changes') }} <span class="mp-muted">({{ count($changes) }})</span></summary>
        <div class="mp-box__body">
            @forelse ($changes as $change)
                <div class="mp-small">
                    <p class="mp-strong">{{ $change->summary }}</p>
                    <p class="mp-muted">{{ __('minepilot::activity.changes.meta', ['step' => $change->stepLabel, 'time' => $change->at->setTimezone($timezone)->format('Y-m-d H:i:s')]) }} @if ($change->path !== null)<code class="mp-break">{{ $change->path }}</code>@endif</p>
                    @include('minepilot::components.diff', ['diff' => $change->diff, 'note' => $change->note])
                </div>
            @empty
                <p class="mp-muted">{{ __('minepilot::activity.dashboard.empty') }}</p>
            @endforelse
        </div>
    </details>

    <details class="mp-box">
        <summary class="mp-box__summary">{{ __('minepilot::activity.dashboard.usage') }} <span class="mp-muted">({{ number_format($dashboard->usage->total->total()) }})</span></summary>
        <div class="mp-box__body mp-scroll">
            <p class="mp-muted">{{ __('minepilot::activity.usage.info') }}</p>
            @if ($dashboard->usage->rows === [])
                <p class="mp-muted">{{ __('minepilot::activity.dashboard.empty') }}</p>
            @else
                <table class="mp-table mp-small">
                    <thead>
                        <tr class="mp-muted">
                            <th scope="col">{{ __('minepilot::activity.usage.agent') }}</th>
                            <th scope="col">{{ __('minepilot::activity.usage.input') }}</th>
                            <th scope="col">{{ __('minepilot::activity.usage.output') }}</th>
                            <th scope="col">{{ __('minepilot::activity.usage.total') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($dashboard->usage->rows as $row)
                            <tr>
                                <th scope="row">{{ $row->label }}</th>
                                <td>{{ number_format($row->usage->inputTokens) }}</td>
                                <td>{{ number_format($row->usage->outputTokens) }}</td>
                                <td>{{ number_format($row->usage->total()) }}</td>
                            </tr>
                        @endforeach
                        <tr class="mp-strong">
                            <th scope="row">{{ __('minepilot::activity.usage.total') }}</th>
                            <td>{{ number_format($dashboard->usage->total->inputTokens) }}</td>
                            <td>{{ number_format($dashboard->usage->total->outputTokens) }}</td>
                            <td>{{ number_format($dashboard->usage->total->total()) }}</td>
                        </tr>
                    </tbody>
                </table>
            @endif
        </div>
    </details>
</section>
