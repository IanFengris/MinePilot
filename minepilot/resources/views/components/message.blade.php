{{-- MinePilot — AI assistant for Minecraft servers on Pelican Panel. Copyright (C) 2026 IanFengris. GPL-3.0-only with additional terms; see LICENSE and NOTICE. --}}
{{-- One chat message. $message: StoredMessage (user or assistant of the main agent). --}}
@inject('presenter', 'MinePilot\Filament\Server\Support\MessagePresenter')
@php($fromUser = $message->role === \MinePilot\Enums\MessageRole::User)
<article class="mp-message {{ $fromUser ? 'mp-message--user' : 'mp-message--assistant' }}">
    <p class="mp-muted">
        {{ $fromUser ? __('minepilot::assistant.messages.you') : __('minepilot::assistant.messages.assistant') }}
        <time datetime="{{ $message->createdAt->toIso8601String() }}">{{ $message->createdAt->setTimezone($timezone)->format('H:i') }}</time>
    </p>

    @if ($fromUser)
        <div class="mp-text">{{ $message->text }}</div>
    @else
        <div class="mp-markdown">{!! $presenter->html($message->text) !!}</div>
    @endif

    @if ($message->attachmentIds !== [])
        <p class="mp-muted">{{ trans_choice('minepilot::assistant.messages.attachments', count($message->attachmentIds), ['count' => count($message->attachmentIds)]) }}</p>
    @endif

    @if ($message->citations !== [])
        <div class="mp-muted">
            {{ __('minepilot::assistant.messages.sources') }}
            <ul>
                @foreach ($message->citations as $citation)
                    @if ($presenter->safeUrl($citation->url) !== null)
                        <li><a class="mp-link" href="{{ $citation->url }}" target="_blank" rel="noopener noreferrer nofollow">{{ $citation->title !== '' ? $citation->title : $citation->url }}</a></li>
                    @endif
                @endforeach
            </ul>
        </div>
    @endif

    @if (! $fromUser)
        @include('minepilot::components.message-usage', ['message' => $message])
    @endif
</article>
