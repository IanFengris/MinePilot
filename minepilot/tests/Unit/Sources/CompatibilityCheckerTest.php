<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Sources;

use MinePilot\Detection\ContentKind;
use MinePilot\Detection\Dto\DetectedServer;
use MinePilot\Detection\Dto\InstalledContent;
use MinePilot\Enums\Edition;
use MinePilot\Enums\ServerSoftware;
use MinePilot\Sources\CompatibilityChecker;
use MinePilot\Sources\Dto\ContentVersion;

final class CompatibilityCheckerTest extends SourceTestCase
{
    private function checker(): CompatibilityChecker
    {
        return new CompatibilityChecker($this->guard());
    }

    /** @param list<string> $loaders @param list<string> $gameVersions */
    private function version(array $loaders = ['paper'], array $gameVersions = ['1.20.4'], string $file = 'thing-1.0.jar', string $url = 'https://cdn.modrinth.com/t.jar', bool $trusted = true, bool $manual = false): ContentVersion
    {
        return new ContentVersion('v', 'Thing', $file, $url, null, null, $gameVersions, $loaders, 'a', 'modrinth', $trusted, null, $manual);
    }

    private function server(ServerSoftware $software = ServerSoftware::Paper, ?string $mc = '1.20.4'): DetectedServer
    {
        return new DetectedServer($software, $software->edition(), $mc);
    }

    public function test_matching_version_and_loader_is_ok_without_warnings(): void
    {
        $report = $this->checker()->check($this->version(), $this->server(), []);

        $this->assertTrue($report->ok);
        $this->assertSame([], $report->warnings);
        $this->assertFalse($report->manualDownloadRequired);
    }

    /** @return array<string, array{ServerSoftware, list<string>, bool}> */
    public static function loaderCases(): array
    {
        return [
            'paper runs bukkit' => [ServerSoftware::Paper, ['bukkit'], true],
            'paper runs spigot' => [ServerSoftware::Paper, ['spigot'], true],
            'spigot does not run paper-only' => [ServerSoftware::Spigot, ['paper'], false],
            'purpur runs paper' => [ServerSoftware::Purpur, ['paper'], true],
            'quilt runs fabric' => [ServerSoftware::Quilt, ['fabric'], true],
            'fabric does not run quilt-only' => [ServerSoftware::Fabric, ['quilt'], false],
            'forge does not run neoforge' => [ServerSoftware::Forge, ['neoforge'], false],
            'neoforge runs neoforge' => [ServerSoftware::NeoForge, ['neoforge'], true],
            'velocity runs velocity' => [ServerSoftware::Velocity, ['velocity'], true],
            'velocity rejects bungeecord' => [ServerSoftware::Velocity, ['bungeecord'], false],
            'waterfall runs bungeecord' => [ServerSoftware::Waterfall, ['bungeecord'], true],
            'paper rejects fabric' => [ServerSoftware::Paper, ['fabric'], false],
            'loader tags are case-insensitive' => [ServerSoftware::Paper, ['Paper'], true],
        ];
    }

    /** @param list<string> $loaders */
    #[\PHPUnit\Framework\Attributes\DataProvider('loaderCases')]
    public function test_loader_mapping(ServerSoftware $software, array $loaders, bool $expected): void
    {
        $report = $this->checker()->check($this->version($loaders), $this->server($software), []);

        $this->assertSame($expected, $report->ok);
    }

    public function test_game_version_prefix_and_mismatch(): void
    {
        $this->assertTrue($this->checker()->check($this->version(gameVersions: ['1.20']), $this->server(), [])->ok);
        $this->assertTrue($this->checker()->check($this->version(gameVersions: ['1.20.x']), $this->server(), [])->ok);
        $this->assertFalse($this->checker()->check($this->version(gameVersions: ['1.2']), $this->server(), [])->ok);

        $report = $this->checker()->check($this->version(gameVersions: ['1.19.4']), $this->server(), []);
        $this->assertFalse($report->ok);
        $this->assertNotEmpty($report->warnings);
    }

    public function test_proxies_ignore_game_versions(): void
    {
        $report = $this->checker()->check($this->version(['velocity'], ['1.8']), $this->server(ServerSoftware::Velocity, null), []);

        $this->assertTrue($report->ok);
        $this->assertSame([], $report->warnings);
    }

    public function test_unknown_information_is_ok_with_could_not_verify_warnings(): void
    {
        $report = $this->checker()->check($this->version([], []), $this->server(ServerSoftware::Paper, null), []);

        $this->assertTrue($report->ok);
        $this->assertContains(trans('minepilot::sources.warnings.loader_unknown'), $report->warnings);
        $this->assertContains(trans('minepilot::sources.warnings.server_version_unknown'), $report->warnings);

        $unknownServer = new DetectedServer(ServerSoftware::Unknown, Edition::Java, '1.20.4');
        $report = $this->checker()->check($this->version(), $unknownServer, []);
        $this->assertTrue($report->ok);
        $this->assertContains(trans('minepilot::sources.warnings.software_unknown'), $report->warnings);

        $report = $this->checker()->check($this->version(gameVersions: []), $this->server(), []);
        $this->assertContains(trans('minepilot::sources.warnings.game_version_unknown'), $report->warnings);
    }

    public function test_duplicates_by_file_and_by_name_are_not_ok(): void
    {
        $sameFile = [new InstalledContent('Thing', '1.0', 'Thing-1.0.JAR', ContentKind::Plugin)];
        $this->assertFalse($this->checker()->check($this->version(), $this->server(), $sameFile)->ok);

        $oldVersion = [new InstalledContent('Thing', '0.9', 'thing-0.9.jar', ContentKind::Plugin)];
        $this->assertFalse($this->checker()->check($this->version(), $this->server(), $oldVersion)->ok);

        $base = [new InstalledContent('Th', '1', 'th-1.jar', ContentKind::Plugin), new InstalledContent('Thing-Core', '1', 'thing-core-1.jar', ContentKind::Plugin)];
        $this->assertTrue($this->checker()->check($this->version(), $this->server(), $base)->ok);

        $this->assertFalse($this->checker()->check($this->version(file: 'thing-bukkit-5.4.jar'), $this->server(), [new InstalledContent('Thing', '', 'Thing.jar', ContentKind::Plugin)])->ok);

        $other = [new InstalledContent('Thingamajig', '1', 'thingamajig-1.jar', ContentKind::Plugin)];
        $this->assertTrue($this->checker()->check($this->version(), $this->server(), $other)->ok);
    }

    public function test_manual_download_is_reported(): void
    {
        $report = $this->checker()->check($this->version(url: '', manual: true), $this->server(), []);

        $this->assertTrue($report->manualDownloadRequired);
        $this->assertContains(trans('minepilot::sources.warnings.manual_download'), $report->warnings);

        $this->assertTrue($this->checker()->check($this->version(url: ''), $this->server(), [])->manualDownloadRequired);
    }

    public function test_unsafe_download_url_is_not_ok(): void
    {
        $report = $this->checker()->check($this->version(url: 'http://internal.example.com/t.jar'), $this->server(), []);

        $this->assertFalse($report->ok);
        $this->assertContains(trans('minepilot::sources.warnings.unsafe_download'), $report->warnings);
    }

    public function test_untrusted_versions_get_a_warning_but_stay_ok(): void
    {
        $report = $this->checker()->check($this->version(trusted: false), $this->server(), []);

        $this->assertTrue($report->ok);
        $this->assertContains(trans('minepilot::sources.warnings.untrusted'), $report->warnings);
    }
}
