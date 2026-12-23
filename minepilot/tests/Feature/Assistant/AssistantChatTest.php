<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use Filament\Notifications\Notification;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use MinePilot\Ai\Dto\Citation;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\ChatMode;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\ProviderType;
use MinePilot\Models\AiConnection;
use MinePilot\Tests\Feature\Assistant\AssistantFixture as A;
use MinePilot\Tests\Feature\Chat\FakeProviderSource;
use MinePilot\Agents\ProviderSource;

test('test_a_sent_message_and_the_answer_survive_leaving_the_page', function () {
    $f = A::make();
    $f->adapter->queueText('Here is the answer');

    A::page($f)->set('draft', 'What is wrong?')->call('send')->assertSet('draft', '');

    A::page($f)->assertSee('What is wrong?')->assertSee('Here is the answer');
});

test('test_header_actions_reach_the_chat_service', function () {
    $f = A::make();

    A::page($f)->call('setMode', ChatMode::Agent->value);
    expect($f->state()->mode)->toBe(ChatMode::Agent);

    $old = $f->state()->id;
    A::page($f)->call('newConversation');
    expect($f->state()->id)->not->toBe($old);

    A::page($f)->call('setModel', 'no-such-model');
    Notification::assertNotified(__('minepilot::chat.errors.unknown_model'));
});

test('test_missing_connection_and_old_wings_show_banners', function () {
    $f = A::make('1.0.0-rc.3');
    app()->instance(ProviderSource::class, new FakeProviderSource($f->adapter, null));

    A::page($f)
        ->assertSee(__('minepilot::assistant.banners.no_connection'))
        ->assertSee('1.0.0-rc.3');
});

test('test_rendered_html_never_contains_credentials', function () {
    $f = A::make();
    $connection = new AiConnection([
        'user_id' => $f->user->id,
        'provider' => ProviderType::OpenAi,
        'credentials' => ['api_key' => 'sk-test-SECRET-VALUE'],
    ]);
    app()->instance(ProviderSource::class, new FakeProviderSource($f->adapter, $connection));

    $page = A::page($f)->call('showPreview')->call('showSummary');

    // html() includes the wire:snapshot attribute, so the Livewire state is checked too.
    expect($page->html())->not->toContain('sk-test-SECRET-VALUE');
});

test('test_message_html_and_source_links_are_made_safe', function () {
    $f = A::make();
    $f->store()->update($f->user->id, $f->server->id, function ($s): void {
        $s->messages[] = new StoredMessage(
            'm1',
            MessageRole::Assistant,
            '<script>alert(1)</script> [x](javascript:alert(2))',
            now()->toImmutable(),
            citations: [new Citation('Bad', 'javascript:alert(3)'), new Citation('Docs', 'https://example.org/a')],
        );
    });

    A::page($f)
        ->assertDontSeeHtml('<script>alert(1)')
        ->assertDontSeeHtml('javascript:alert')
        ->assertSeeHtml('https://example.org/a');
});

/** @return list<string> */
function assistantViewFiles(): array
{
    $views = dirname(__DIR__, 3).'/resources/views';
    $files = [$views.'/livewire/assistant-chat.blade.php', $views.'/filament/ai-assistant.blade.php'];
    foreach (['message', 'plan-card', 'read-request-card', 'mode-switch-card', 'shared-data-preview', 'banner'] as $name) {
        $files[] = $views.'/components/'.$name.'.blade.php';
    }
    foreach (File::files($views.'/livewire/assistant') as $file) {
        $files[] = $file->getPathname();
    }

    return $files;
}

test('test_views_contain_no_hard_coded_ui_text', function () {
    foreach (assistantViewFiles() as $file) {
        $source = (string) file_get_contents($file);
        foreach ([
            '/\{\{--.*?--\}\}/s', '/@script.*?@endscript/s', '/@php\b(?!\().*?@endphp/s', '/<style>.*?<\/style>/s',
            '/\{\{.*?\}\}|\{!!.*?!!\}/s', '/@\w+\s*(\((?:[^()]++|(?1))*\))?/',
            '/<[^<>"\']*(?:(?:"[^"]*"|\'[^\']*\')[^<>"\']*)*>/s',
        ] as $pattern) {
            $source = (string) preg_replace($pattern, ' ', $source);
        }

        expect(preg_match('/[A-Za-z]{2,}/', $source))->toBe(0, basename($file).': '.trim($source));
    }
});

test('test_every_assistant_translation_key_used_in_the_views_exists', function () {
    foreach (assistantViewFiles() as $file) {
        preg_match_all("/'(minepilot::[a-z_]+\.[a-z_.]+[a-z])'/", (string) file_get_contents($file), $matches);
        foreach ($matches[1] as $key) {
            if (view()->exists($key)) {
                continue; // an @include() name, not a translation key
            }
            expect(Lang::has($key))->toBeTrue($key);
        }
    }
});
