<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

/*
 * Static model data for the ChatGPT plan login (same models as OpenAI; the live list is filtered by the account). Live model lists only give ids,
 * so StaticModelCatalog uses this to fill in the rest. Unknown ids get the defaults. Keep ids in
 * "best first" order inside each tier: AutoModelSelector takes the first model of a tier.
 * Row: id, label, tier (light|standard|reasoning), context window in tokens, images, tools.
 */

return [
    ['id' => 'gpt-6-luna', 'label' => 'GPT-6 Luna', 'tier' => 'light', 'context' => 1050000, 'images' => true, 'tools' => true],
    ['id' => 'gpt-6.2-sol', 'label' => 'GPT-6.2 Sol', 'tier' => 'standard', 'context' => 1050000, 'images' => true, 'tools' => true],
    ['id' => 'gpt-6.1-terra', 'label' => 'GPT-6.1 Terra', 'tier' => 'standard', 'context' => 1050000, 'images' => true, 'tools' => true],
    ['id' => 'gpt-6.3-astra', 'label' => 'GPT-6.3 Astra', 'tier' => 'reasoning', 'context' => 1050000, 'images' => true, 'tools' => true],
];
