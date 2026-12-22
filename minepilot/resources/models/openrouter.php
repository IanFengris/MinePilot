<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

/*
 * Static model data for OpenRouter (ids are vendor/model; the live list is authoritative). Live model lists only give ids,
 * so StaticModelCatalog uses this to fill in the rest. Unknown ids get the defaults. Keep ids in
 * "best first" order inside each tier: AutoModelSelector takes the first model of a tier.
 * Row: id, label, tier (light|standard|reasoning), context window in tokens, images, tools.
 */

return [
    ['id' => 'anthropic/claude-haiku-5.5', 'label' => 'Claude Haiku 5.5', 'tier' => 'light', 'context' => 200000, 'images' => true, 'tools' => true],
    ['id' => 'anthropic/claude-sonnet-5.5', 'label' => 'Claude Sonnet 5.5', 'tier' => 'standard', 'context' => 200000, 'images' => true, 'tools' => true],
    ['id' => 'openai/gpt-6.2-sol', 'label' => 'GPT-6.2 Sol', 'tier' => 'standard', 'context' => 1050000, 'images' => true, 'tools' => true],
    ['id' => 'anthropic/claude-opus-5.5', 'label' => 'Claude Opus 5.5', 'tier' => 'reasoning', 'context' => 200000, 'images' => true, 'tools' => true],
];
