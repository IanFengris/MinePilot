<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Tools;

use App\Models\Server;
use App\Models\User;
use Carbon\CarbonImmutable;
use Mockery;
use MinePilot\Access\AccessGuard;
use MinePilot\Access\PathGuard;
use MinePilot\Access\PermissionMap;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ReadGrant;
use MinePilot\Detection\InstalledContentScanner;
use MinePilot\Detection\MinecraftDetector;
use MinePilot\Detection\MinecraftEnabledResolver;
use MinePilot\Enums\AgentRole;
use MinePilot\Enums\ChatMode;
use MinePilot\Enums\ServerSoftware;
use MinePilot\Security\RedactionRules;
use MinePilot\Security\SecretRedactor;
use MinePilot\Support\Clock;
use MinePilot\Tests\Fakes\FakeServerGateway;
use MinePilot\Tests\Unit\Detection\DetectionFixtures;
use MinePilot\Tests\Unit\Detection\InMemoryEggMappingStore;
use MinePilot\Tools\Server\InstalledContentFormatter;
use MinePilot\Tools\Server\ReadAuthorizer;
use MinePilot\Tools\ToolActivity;
use MinePilot\Tools\ToolContext;
use MinePilot\Tools\ToolSupport;

/**
 * Wires the real guards, detector, scanner and redactor around a FakeServerGateway so tool tests run without
 * Wings, a database or an AI. Native Pelican permissions can be taken away by key through $denied.
 */
final class ToolFixtures
{
    private const EGG_ID = 9001;

    public readonly FakeServerGateway $gateway;

    public readonly RecordingActivitySink $sink;

    public readonly ReadAuthorizer $reads;

    public readonly MinecraftDetector $detector;

    public readonly InstalledContentScanner $scanner;

    public readonly ToolSupport $support;

    public readonly SecretRedactor $redactor;

    public readonly Server $server;

    /** @param list<string> $denied permission keys the test user does NOT hold */
    public function __construct(?FakeServerGateway $gateway = null, public readonly array $denied = [])
    {
        $this->gateway = $gateway ?? new FakeServerGateway();
        $this->sink = new RecordingActivitySink();
        $this->redactor = new SecretRedactor(new RedactionRules());
        $this->support = new ToolSupport($this->redactor, new ToolActivity(new Clock(), $this->redactor, $this->sink));

        $store = new InMemoryEggMappingStore();
        $store->mappings[self::EGG_ID] = DetectionFixtures::mapping(self::EGG_ID, ServerSoftware::Paper, true, false);
        $this->detector = DetectionFixtures::detector($this->gateway, $store);
        $this->scanner = new InstalledContentScanner($this->gateway, $this->detector);

        $paths = new PathGuard();
        $this->reads = new ReadAuthorizer(
            new AccessGuard(new PermissionMap(), $paths, new MinecraftEnabledResolver($store, $this->detector)),
            $paths,
        );

        $this->server = DetectionFixtures::server(self::EGG_ID, 'Paper', [], self::EGG_ID);
        $this->server->forceFill(['name' => 'Survival', 'memory' => 4096, 'disk' => 0, 'cpu' => 200]);
    }

    /** @param list<string> $grantedPaths paths the user allowed the AI to read */
    public function context(array $grantedPaths = [], ChatMode $mode = ChatMode::Ask, AgentRole $role = AgentRole::Main): ToolContext
    {
        $state = ConversationState::create(1, 1, CarbonImmutable::now());
        $state->mode = $mode;
        if ($grantedPaths !== []) {
            $state->readGrants[] = new ReadGrant($grantedPaths, CarbonImmutable::now());
        }

        $denied = $this->denied;
        $user = Mockery::mock(User::class)->makePartial();
        $user->shouldReceive('can')->andReturnUsing(
            static fn (mixed $ability): bool => ! in_array($ability, $denied, true),
        );

        return new ToolContext($user, $this->server, $state, $role === AgentRole::Main ? 'main' : 'sub-1', $role);
    }

    public function content(): InstalledContentFormatter
    {
        return new InstalledContentFormatter();
    }
}
