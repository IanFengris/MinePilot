<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Exceptions;

/** An AI provider call failed. The kind decides the user-facing text. */
final class ProviderError extends MinePilotException
{
    public const KIND_AUTH = 'auth';
    public const KIND_RATE_LIMIT = 'rate_limit';
    public const KIND_PLAN_LIMIT = 'plan_limit';
    public const KIND_CONTEXT_TOO_LONG = 'context_too_long';
    public const KIND_BAD_REQUEST = 'bad_request';
    public const KIND_UNAVAILABLE = 'unavailable';
    public const KIND_REAUTH_REQUIRED = 'reauth_required';

    private const KINDS = [
        self::KIND_AUTH, self::KIND_RATE_LIMIT, self::KIND_PLAN_LIMIT, self::KIND_CONTEXT_TOO_LONG,
        self::KIND_BAD_REQUEST, self::KIND_UNAVAILABLE, self::KIND_REAUTH_REQUIRED,
    ];

    public function __construct(public readonly string $kind, string $message = 'Provider error')
    {
        parent::__construct($message);
    }

    public function userMessage(): string
    {
        $kind = in_array($this->kind, self::KINDS, true) ? $this->kind : 'unknown';

        return __('minepilot::exceptions.provider_error.'.$kind);
    }
}
