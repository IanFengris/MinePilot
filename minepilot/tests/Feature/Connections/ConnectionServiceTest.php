<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use App\Models\User;
use MinePilot\Connections\ConnectionCard;
use MinePilot\Connections\ConnectionService;
use MinePilot\Connections\ConnectionStatus;
use MinePilot\Connections\InvalidConnectionInput;
use MinePilot\Connections\Contracts\OAuthConnector;
use MinePilot\Connections\Contracts\UrlValidator;
use MinePilot\Enums\ProviderType;
use MinePilot\Exceptions\AccessDenied;
use MinePilot\Exceptions\UnsafeUrl;
use MinePilot\Models\AiConnection;
use MinePilot\Support\Net\ResolvingUrlValidator;
use MinePilot\Tests\Fakes\FakeOAuthConnector;
use MinePilot\Tests\Unit\Connections\ArrayHostResolver;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use MinePilot\Support\CacheKeys;

const SECRET_KEY = 'sk-super-secret-value-0123456789abcd';

function makeService(?FakeOAuthConnector $oauth = null): ConnectionService
{
    app()->instance(OAuthConnector::class, $oauth ?? new FakeOAuthConnector());
    app()->instance(UrlValidator::class, new ResolvingUrlValidator(new ArrayHostResolver(['ollama.test' => ['93.184.216.34']])));
    Http::fake(['*' => Http::response([], 500)]); // providers unreachable: the bundled model lists are used

    return app(ConnectionService::class);
}

test('test_api_key_is_never_shown_back', function () {
    $user = User::factory()->create();
    $service = makeService();
    $service->connectWithApiKey($user, ProviderType::OpenAi, SECRET_KEY);

    $cards = $service->cards($user);
    $openAi = collect($cards)->first(fn (ConnectionCard $c) => $c->provider === ProviderType::OpenAi);

    expect($openAi->status)->toBe(ConnectionStatus::Connected)
        ->and($openAi->hint)->toBe('••••abcd')
        ->and(serialize($cards))->not->toContain(SECRET_KEY)
        ->and(json_encode($service->defaultFor($user)))->not->toContain(SECRET_KEY);
});

test('test_user_b_cannot_touch_user_a_connection', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $service = makeService();
    $connection = $service->connectWithApiKey($a, ProviderType::OpenAi, SECRET_KEY);

    expect(fn () => $service->findById($b, $connection->id))->toThrow(AccessDenied::class)
        ->and(fn () => $service->assertOwns($b, $connection))->toThrow(AccessDenied::class)
        ->and(fn () => $service->disconnect($b, ProviderType::OpenAi))->toThrow(InvalidConnectionInput::class)
        ->and(fn () => $service->setDefault($b, ProviderType::OpenAi))->toThrow(InvalidConnectionInput::class)
        ->and($service->defaultFor($b))->toBeNull()
        ->and(AiConnection::query()->count())->toBe(1);
});

test('test_disconnect_removes_row_and_promotes_another_default', function () {
    $user = User::factory()->create();
    $service = makeService();
    $service->connectWithApiKey($user, ProviderType::OpenAi, SECRET_KEY);
    $service->connectWithApiKey($user, ProviderType::Gemini, 'gemini-key-123456');

    expect($service->defaultFor($user)->provider)->toBe(ProviderType::OpenAi);

    $service->disconnect($user, ProviderType::OpenAi);

    expect($service->connectionFor($user, ProviderType::OpenAi))->toBeNull()
        ->and($service->defaultFor($user)->provider)->toBe(ProviderType::Gemini);
});

test('test_set_default_keeps_a_single_default_and_stores_model', function () {
    $user = User::factory()->create();
    $service = makeService();
    $service->connectWithApiKey($user, ProviderType::OpenAi, SECRET_KEY);
    $service->connectWithApiKey($user, ProviderType::Gemini, 'gemini-key-123456');

    $service->setDefault($user, ProviderType::Gemini, 'gemini-3.8-flash');

    expect(AiConnection::query()->where('is_default', true)->count())->toBe(1)
        ->and($service->defaultFor($user)->default_model)->toBe('gemini-3.8-flash');
});

test('test_set_default_rejects_a_model_the_catalog_does_not_know', function () {
    $user = User::factory()->create();
    $service = makeService();
    $service->connectWithApiKey($user, ProviderType::Gemini, 'gemini-key-123456');

    expect(fn () => $service->setDefault($user, ProviderType::Gemini, 'made-up-model'))->toThrow(InvalidConnectionInput::class)
        ->and($service->defaultFor($user)->default_model)->toBeNull();
});

test('test_reconnect_and_disconnect_drop_the_cached_model_list', function () {
    $user = User::factory()->create();
    $service = makeService();
    $key = CacheKeys::models($user->id, ProviderType::Gemini->value);

    $service->connectWithApiKey($user, ProviderType::Gemini, 'gemini-key-123456');
    Cache::put($key, [], 3600);
    $service->connectWithApiKey($user, ProviderType::Gemini, 'gemini-key-other-00');
    expect(Cache::has($key))->toBeFalse();

    Cache::put($key, [], 3600);
    $service->disconnect($user, ProviderType::Gemini);
    expect(Cache::has($key))->toBeFalse();
});

test('test_reconnect_replaces_key_without_duplicating_row', function () {
    $user = User::factory()->create();
    $service = makeService();
    $service->connectWithApiKey($user, ProviderType::OpenAi, SECRET_KEY);
    $service->connectWithApiKey($user, ProviderType::OpenAi, 'sk-new-key-0000000000000000');

    expect(AiConnection::query()->count())->toBe(1)
        ->and($service->connectionFor($user, ProviderType::OpenAi)->credentials['api_key'])->toBe('sk-new-key-0000000000000000');
});

test('test_empty_key_and_oauth_provider_are_rejected', function () {
    $user = User::factory()->create();
    $service = makeService();

    expect(fn () => $service->connectWithApiKey($user, ProviderType::Anthropic, '  '))->toThrow(InvalidConnectionInput::class)
        ->and(fn () => $service->connectWithApiKey($user, ProviderType::ChatGptPlan, SECRET_KEY))->toThrow(InvalidConnectionInput::class);
});

test('test_ollama_needs_http_url_and_respects_private_setting', function () {
    $user = User::factory()->create();
    $service = makeService();

    expect(fn () => $service->connectWithApiKey($user, ProviderType::Ollama, '', 'ftp://example.com'))->toThrow(UnsafeUrl::class)
        ->and(fn () => $service->connectWithApiKey($user, ProviderType::Ollama, '', null))->toThrow(InvalidConnectionInput::class)
        ->and(fn () => $service->connectWithApiKey($user, ProviderType::Ollama, '', 'http://127.0.0.1:11434'))->toThrow(UnsafeUrl::class)
        ->and(fn () => $service->connectWithApiKey($user, ProviderType::Ollama, '', 'http://2130706433/'))->toThrow(UnsafeUrl::class);

    config()->set('minepilot.allow_private_ollama', true);
    $connection = $service->connectWithApiKey($user, ProviderType::Ollama, '', 'http://127.0.0.1:11434/');

    expect($connection->base_url)->toBe('http://127.0.0.1:11434');
});

test('test_chatgpt_card_is_hidden_when_admin_disables_it', function () {
    $user = User::factory()->create();
    $service = makeService();
    $has = fn () => collect($service->cards($user))->contains(fn (ConnectionCard $c) => $c->provider === ProviderType::ChatGptPlan);

    config()->set('minepilot.chatgpt_plan_login', true);
    expect($has())->toBeTrue();

    config()->set('minepilot.chatgpt_plan_login', false);
    expect($has())->toBeFalse();

    (new FakeOAuthConnector())->importCredentials($user, ['access_token' => 'at', 'email' => 'me@example.test']);
    expect($has())->toBeTrue(); // a stored sign-in can still be deleted
});

test('test_disconnecting_chatgpt_goes_through_the_connector', function () {
    $user = User::factory()->create();
    $oauth = new FakeOAuthConnector();
    $service = makeService($oauth);
    $oauth->importCredentials($user, ['access_token' => 'at', 'email' => 'me@example.test']);

    $service->disconnect($user, ProviderType::ChatGptPlan);

    expect($oauth->disconnected)->toHaveCount(1)
        ->and(AiConnection::query()->count())->toBe(0);
});

test('test_claude_has_no_oauth_provider', function () {
    expect(ProviderType::Anthropic->defaultAuthType()->value)->toBe('api_key');
});
