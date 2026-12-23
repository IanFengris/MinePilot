<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Ai\Providers\ProviderErrorMapper;
use MinePilot\Ai\Providers\SseResponseReader;

test('test_sse_lines_are_not_split_inside_multibyte_characters', function () {
    $body = "event: x\r\ndata: {\"type\":\"response.completed\",\"response\":{\"output\":[\"✅ Å\"]}}\r\n";

    $response = (new SseResponseReader(new ProviderErrorMapper()))->completedResponse($body);

    expect($response['output'])->toBe(['✅ Å']);
});
