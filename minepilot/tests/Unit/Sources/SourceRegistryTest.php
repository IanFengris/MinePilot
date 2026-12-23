<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Sources;

use Database\Seeders\MinePilotSeeder;
use MinePilot\Models\InstallSource;
use MinePilot\Sources\CurseForgeSource;
use MinePilot\Sources\ModrinthSource;
use MinePilot\Sources\SourceKey;
use MinePilot\Sources\SourceRegistry;
use MinePilot\Tests\FeatureTestCase;

final class SourceRegistryTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        require_once dirname(__DIR__, 3).'/database/Seeders/MinePilotSeeder.php';
    }

    public function test_seeder_enables_everything_but_curseforge_and_is_idempotent(): void
    {
        (new MinePilotSeeder())->run();
        InstallSource::query()->where('key', SourceKey::Modrinth->value)->update(['enabled' => false]);
        (new MinePilotSeeder())->run();

        $this->assertSame(count(SourceKey::cases()), InstallSource::query()->count());
        $this->assertFalse(InstallSource::query()->where('key', 'curseforge')->value('enabled'));
        $this->assertFalse(InstallSource::query()->where('key', 'modrinth')->value('enabled'), 'admin choice survives a re-run');
        $this->assertTrue(InstallSource::query()->where('key', 'hangar')->value('enabled'));
    }

    public function test_only_enabled_sources_are_returned(): void
    {
        (new MinePilotSeeder())->run();
        $registry = new SourceRegistry();

        $keys = array_map(fn ($s) => $s->key(), $registry->enabled());

        $this->assertNotContains('curseforge', $keys);
        $this->assertContains('modrinth', $keys);
        $this->assertInstanceOf(ModrinthSource::class, $registry->find('modrinth'));
        $this->assertNull($registry->find('curseforge'));
        $this->assertNull($registry->find('nope'));
    }

    public function test_curseforge_needs_an_enabled_row_and_an_api_key(): void
    {
        (new MinePilotSeeder())->run();
        $row = InstallSource::query()->where('key', 'curseforge')->firstOrFail();
        $registry = new SourceRegistry();

        $row->update(['enabled' => true]);
        $this->assertNull($registry->find('curseforge'), 'enabled without a key is skipped');

        $row->update(['api_key' => 'abc']);
        $this->assertInstanceOf(CurseForgeSource::class, $registry->find('curseforge'));
        $this->assertNotSame('abc', \Illuminate\Support\Facades\DB::table('minepilot_install_sources')->where('key', 'curseforge')->value('api_key'), 'key is stored encrypted');
    }
}
