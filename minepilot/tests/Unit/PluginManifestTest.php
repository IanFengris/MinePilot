<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit;

use App\Models\Subuser;
use MinePilot\Tests\TestCase;

/**
 * Smoke tests for the plugin skeleton: manifest, config keys and the
 * registered subuser permission group.
 */
final class PluginManifestTest extends TestCase
{
    public function test_manifest_has_no_meta_and_matches_folder_layout(): void
    {
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/plugin.json'), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('minepilot', $manifest['id']);
        $this->assertSame('MinePilot', $manifest['namespace']);
        $this->assertSame('MinePilotPlugin', $manifest['class']);
        $this->assertArrayNotHasKey('meta', $manifest);
    }

    public function test_config_contains_every_documented_key(): void
    {
        $keys = [
            'queue', 'log_channel', 'conversation_ttl_minutes', 'poll_interval_ms', 'status_poll_seconds',
            'compaction_threshold', 'response_reserve_tokens', 'max_steps_per_turn', 'max_file_read_bytes',
            'max_attachment_bytes', 'max_attachments_per_message', 'web_fetch_timeout_seconds',
            'web_fetch_max_bytes', 'searxng_url', 'snapshot_defaults', 'major_step_types', 'container_root',
            'denied_paths', 'allow_private_ollama',
        ];

        foreach ($keys as $key) {
            $this->assertTrue(array_key_exists($key, config('minepilot')), "Missing config key: $key");
        }
        $this->assertFalse(config('minepilot.allow_private_ollama'));
    }

    public function test_subuser_permission_group_is_registered(): void
    {
        $this->assertContains('minepilot.use', Subuser::allPermissionKeys());
    }
}
