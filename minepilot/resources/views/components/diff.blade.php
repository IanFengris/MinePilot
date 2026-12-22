{{-- MinePilot — AI assistant for Minecraft servers on Pelican Panel. Copyright (C) 2026 IanFengris. GPL-3.0-only with additional terms; see LICENSE and NOTICE. --}}
{{-- Unified diff. Include with: @include('minepilot::components.diff', ['diff' => $text, 'note' => $optionalNote]) --}}
@if (! empty($note))
    <p class="text-sm text-gray-500 dark:text-gray-400">{{ $note }}</p>
@endif
@if (! empty($diff))
    <pre class="overflow-x-auto rounded-lg bg-gray-50 p-3 text-xs dark:bg-gray-900"><code>@foreach (preg_split('/\R/', $diff) as $line)<span class="block {{ match (true) {
        str_starts_with($line, '+++'), str_starts_with($line, '---') => 'font-semibold text-gray-600 dark:text-gray-300',
        str_starts_with($line, '+') => 'bg-success-50 text-success-700 dark:bg-success-950 dark:text-success-400',
        str_starts_with($line, '-') => 'bg-danger-50 text-danger-700 dark:bg-danger-950 dark:text-danger-400',
        str_starts_with($line, '@@') => 'text-primary-600 dark:text-primary-400',
        default => 'text-gray-700 dark:text-gray-300',
    } }}">{{ $line }}</span>@endforeach</code></pre>
@endif
