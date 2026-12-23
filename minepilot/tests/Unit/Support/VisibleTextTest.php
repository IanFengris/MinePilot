<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Support\VisibleText;

test('test_hidden_and_reordering_characters_become_visible', function () {
    expect(VisibleText::of("a\u{202E}b\u{200B}c\x07"))->toBe('a⟨U+202E⟩b⟨U+200B⟩c⟨U+0007⟩')
        ->and(VisibleText::of("§aÄ ✅\tx\n"))->toBe("§aÄ ✅\tx\n");
});
