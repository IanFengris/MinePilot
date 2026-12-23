<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Connections\OAuth;

use App\Models\User;

/**
 * Provides the stable, opaque `ext_agent_host_id` OpenAI requires ("urn:uuid:<uuid v4>").
 *
 * It is derived with HMAC from the panel's APP_KEY and the user id, so it is the same for the same
 * user on this installation for ever (no storage needed, it survives disconnecting), differs per
 * user and installation, and reveals neither the user id nor the key.
 */
final class HostIdProvider
{
    private const URN_PREFIX = 'urn:uuid:';

    public function hostIdFor(User $user): string
    {
        $bytes = substr(hash_hmac('sha256', 'minepilot:agent_host:'.$user->id, (string) config('app.key'), true), 0, 16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40); // UUID version 4
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80); // RFC 4122 variant
        $hex = bin2hex($bytes);

        return self::URN_PREFIX.sprintf('%s-%s-%s-%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20));
    }
}
