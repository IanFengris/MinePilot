{{-- MinePilot — AI assistant for Minecraft servers on Pelican Panel. Copyright (C) 2026 IanFengris. GPL-3.0-only with additional terms; see LICENSE and NOTICE. --}}
{{-- Unified diff. Include with: @include('minepilot::components.diff', ['diff' => $text, 'note' => $optionalNote]) --}}
@if (! empty($note))
    <p class="mp-muted">{{ $note }}</p>
@endif
@if (! empty($diff))
    <pre class="mp-diff"><code>@foreach (preg_split('/\r\n|\n|\r/', $diff) as $line)<span class="mp-diff__line {{ match (true) {
        preg_match('~^(?:--- (?:a/|before: )|\+\+\+ (?:b/|now: ))~', $line) === 1 => 'mp-diff__line--file',
        str_starts_with($line, '+') => 'mp-diff__line--add',
        str_starts_with($line, '-') => 'mp-diff__line--del',
        str_starts_with($line, '@@') => 'mp-diff__line--hunk',
        default => '',
    } }}">{{ \MinePilot\Support\VisibleText::of($line) }}</span>@endforeach</code></pre>
@endif
