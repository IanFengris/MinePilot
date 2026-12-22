<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

/*
 * Static model data for Google Gemini API keys. Live model lists only give ids,
 * so StaticModelCatalog uses this to fill in the rest. Unknown ids get the defaults. Keep ids in
 * "best first" order inside each tier: AutoModelSelector takes the first model of a tier.
 * Row: id, label, tier (light|standard|reasoning), context window in tokens, images, tools.
 */

return [
    ['id' => 'gemini-3.5-flash-lite', 'label' => 'Gemini 3.5 Flash-Lite', 'tier' => 'light', 'context' => 1000000, 'images' => true, 'tools' => true],
    ['id' => 'gemini-helium', 'label' => 'Gemini Helium', 'tier' => 'light', 'context' => 1000000, 'images' => true, 'tools' => true],
    ['id' => 'gemini-3.8-flash', 'label' => 'Gemini 3.8 Flash', 'tier' => 'standard', 'context' => 1000000, 'images' => true, 'tools' => true],
    ['id' => 'gemini-3.6-flash', 'label' => 'Gemini 3.6 Flash', 'tier' => 'standard', 'context' => 1000000, 'images' => true, 'tools' => true],
    ['id' => 'gemini-4-neon', 'label' => 'Gemini 4 Neon', 'tier' => 'standard', 'context' => 1000000, 'images' => true, 'tools' => true],
    ['id' => 'gemini-3.1-pro-preview', 'label' => 'Gemini 3.1 Pro (preview)', 'tier' => 'reasoning', 'context' => 1000000, 'images' => true, 'tools' => true],
    ['id' => 'gemini-4-carbon', 'label' => 'Gemini 4 Carbon', 'tier' => 'reasoning', 'context' => 1000000, 'images' => true, 'tools' => true],
];
