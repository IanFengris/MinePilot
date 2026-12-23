<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Connections\ConnectionCard;
use MinePilot\Connections\ConnectionStatus;
use MinePilot\Connections\OAuth\OAuthCredentials;
use MinePilot\Enums\AuthType;
use MinePilot\Enums\ProviderType;
use MinePilot\Models\AiConnection;

function chatgptRow(array $extra = []): AiConnection
{
    return AiConnection::factory()->create([
        'provider' => ProviderType::ChatGptPlan,
        'auth_type' => AuthType::OAuth,
        'credentials' => array_merge(['client_id' => 'oaiapp_x', 'access_token' => 'a', 'refresh_token' => 'r', 'email' => 'me@example.test'], $extra),
    ]);
}

test('test_card_shows_an_error_when_the_refresher_flagged_the_sign_in', function () {
    // The flag is written through OAuthCredentials, exactly as TokenRefresher does it.
    $row = chatgptRow();
    $row->forceFill(['credentials' => OAuthCredentials::fromConnection($row)->markedForReauth()->toArray()])->save();

    $card = ConnectionCard::fromConnection(ProviderType::ChatGptPlan, $row->fresh());

    expect($card->status)->toBe(ConnectionStatus::Error)
        ->and($card->needsReauth)->toBeTrue();
});

test('test_card_uses_the_shared_flag_key', function () {
    $card = ConnectionCard::fromConnection(ProviderType::ChatGptPlan, chatgptRow([OAuthCredentials::KEY_NEEDS_REAUTH => true]));

    expect($card->needsReauth)->toBeTrue()
        ->and(ConnectionCard::fromConnection(ProviderType::ChatGptPlan, chatgptRow())->status)->toBe(ConnectionStatus::Connected);
});
