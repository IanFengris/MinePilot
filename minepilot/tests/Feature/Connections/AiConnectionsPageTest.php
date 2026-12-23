<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use MinePilot\Connections\ConnectionService;
use MinePilot\Connections\Contracts\OAuthConnector;
use MinePilot\Connections\Contracts\UrlValidator;
use MinePilot\Enums\ProviderType;
use MinePilot\Filament\App\Pages\AiConnections;
use MinePilot\Support\Net\ResolvingUrlValidator;
use MinePilot\Tests\Fakes\FakeOAuthConnector;
use MinePilot\Tests\Unit\Connections\ArrayHostResolver;

// Rule 4: a stored credential never reaches the rendered page or a Livewire property.
// UNVERIFIED in this environment (no PHP): needs Pelican's app panel to be bootable in tests.
test('test_rendered_page_and_livewire_state_never_contain_the_api_key', function () {
    $key = 'sk-render-test-secret-0123456789zz';
    app()->instance(OAuthConnector::class, new FakeOAuthConnector());
    app()->instance(UrlValidator::class, new ResolvingUrlValidator(new ArrayHostResolver()));
    $user = User::factory()->create();
    app(ConnectionService::class)->connectWithApiKey($user, ProviderType::OpenAi, $key);

    Filament::setCurrentPanel(Filament::getPanel('app'));
    $component = Livewire::actingAs($user)->test(AiConnections::class)->assertSee('••••89zz')->assertDontSee($key);

    expect($component->html())->not->toContain($key); // html() includes the wire:snapshot attribute, i.e. all public state
});

test('test_chatgpt_auth_url_property_cannot_be_written_from_the_browser', function () {
    $user = User::factory()->create();
    Filament::setCurrentPanel(Filament::getPanel('app'));

    expect(fn () => Livewire::actingAs($user)->test(AiConnections::class)->set('chatgptAuthUrl', 'javascript:alert(1)'))
        ->toThrow(CannotUpdateLockedPropertyException::class);
});
