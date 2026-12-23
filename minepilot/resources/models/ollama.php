<?php
// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

/*
 * Static model data for Ollama (local models; the live list shows what the user pulled). Live model lists only give ids,
 * so StaticModelCatalog uses this to fill in the rest. Unknown ids get the defaults. Keep ids in
 * "best first" order inside each tier: AutoModelSelector takes the first model of a tier.
 * Row: id, label, tier (light|standard|reasoning), context window in tokens, images, tools.
 */

// OllamaChatMapper asks for this window (num_ctx); a bigger number here would let Ollama cut old messages silently.
return [
    ['id' => 'llama3.2', 'label' => 'Llama 3.2', 'tier' => 'light', 'context' => 32000, 'images' => false, 'tools' => true],
    ['id' => 'llama3.1', 'label' => 'Llama 3.1', 'tier' => 'standard', 'context' => 32000, 'images' => false, 'tools' => true],
    ['id' => 'qwen3', 'label' => 'Qwen 3', 'tier' => 'standard', 'context' => 32000, 'images' => false, 'tools' => true],
    ['id' => 'gpt-oss', 'label' => 'gpt-oss', 'tier' => 'reasoning', 'context' => 32000, 'images' => false, 'tools' => true],
];
