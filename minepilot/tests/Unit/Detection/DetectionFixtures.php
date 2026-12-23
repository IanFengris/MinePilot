<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Unit\Detection;

use App\Models\Egg;
use App\Models\EggVariable;
use App\Models\Server;
use Illuminate\Database\Eloquent\Collection;
use MinePilot\Detection\Contracts\EggMappingStore;
use MinePilot\Detection\DetectionRules;
use MinePilot\Detection\MinecraftDetector;
use MinePilot\Detection\ServerMetadataReader;
use MinePilot\Detection\ServerPropertiesReader;
use MinePilot\Detection\VersionDetector;
use MinePilot\Enums\ServerSoftware;
use MinePilot\Models\EggMapping;
use MinePilot\Tests\Fakes\FakeServerGateway;

/** Builds fake servers, one fixture file tree per software, and a detector wired to them. */
final class DetectionFixtures
{
    public const PROPERTIES = "motd=Hello\nrcon.password=hunter2\nlevel-name=world\nmax-players=20\n";

    /** @var array<string, list<string>> root-relative file paths per software */
    private const TREES = [
        'paper' => ['config/paper-global.yml', 'spigot.yml', 'bukkit.yml', 'server.properties'],
        'purpur' => ['purpur.yml', 'config/paper-global.yml', 'spigot.yml', 'server.properties'],
        'spigot' => ['spigot.yml', 'bukkit.yml', 'server.properties'],
        'vanilla' => ['server.properties', 'eula.txt'],
        'fabric' => ['fabric-server-launch.jar', '.fabric/server/x.jar', 'server.properties'],
        'forge' => ['libraries/net/minecraftforge/forge/a.jar', 'server.properties'],
        'neoforge' => ['libraries/net/neoforged/neoforge/a.jar', 'server.properties'],
        'quilt' => ['quilt-server-launch.jar', 'server.properties'],
        'velocity' => ['velocity.toml', 'forwarding.secret'],
        'bungeecord' => ['config.yml', 'modules/cmd_list.jar'],
        'waterfall' => ['waterfall.yml', 'config.yml', 'modules/cmd_list.jar'],
        'bedrock' => ['bedrock_server', 'server.properties', 'allowlist.json'],
        'pocketmine' => ['PocketMine-MP.phar', 'pocketmine.yml', 'server.properties'],
        'unknown' => ['readme.txt'],
    ];

    /** @return list<string> */
    public static function softwareNames(): array
    {
        return array_keys(self::TREES);
    }

    public static function tree(ServerSoftware $software): FakeServerGateway
    {
        $gateway = new FakeServerGateway();
        foreach (self::TREES[$software->value] as $path) {
            $gateway->put($path, $path === 'server.properties' ? self::PROPERTIES : 'x');
            $parts = explode('/', $path);
            for ($i = 1; $i < count($parts); $i++) {
                $gateway->directories[implode('/', array_slice($parts, 0, $i))] = true;
            }
        }

        return $gateway;
    }

    /** @param array<string, string> $variables env name => value */
    public static function server(int $id, string $eggName = 'Minecraft Java', array $variables = [], int $eggId = 0): Server
    {
        $egg = (new Egg())->forceFill(['id' => $eggId ?: $id, 'name' => $eggName, 'tags' => [], 'docker_images' => [], 'startup_commands' => ['Default' => 'java -jar server.jar']]);
        $server = (new Server())->forceFill(['id' => $id, 'egg_id' => $egg->id, 'startup' => 'java -jar server.jar', 'image' => 'java_21']);
        $vars = array_map(
            fn (string $name, string $value) => (new EggVariable())->forceFill(['env_variable' => $name, 'server_value' => $value, 'default_value' => '']),
            array_keys($variables),
            array_values($variables),
        );

        return $server->setRelation('egg', $egg)->setRelation('variables', new Collection($vars));
    }

    public static function detector(FakeServerGateway $gateway, ?EggMappingStore $store = null): MinecraftDetector
    {
        return new MinecraftDetector(
            $gateway,
            new DetectionRules(),
            new ServerMetadataReader(),
            new ServerPropertiesReader($gateway),
            new VersionDetector($gateway),
            $store ?? new InMemoryEggMappingStore(),
        );
    }

    public static function mapping(int $eggId, ServerSoftware $software, bool $enabled, bool $automatic): EggMapping
    {
        return (new EggMapping())->forceFill([
            'egg_id' => $eggId, 'software' => $software, 'edition' => $software->edition(),
            'enabled' => $enabled, 'detected_automatically' => $automatic,
        ]);
    }
}
