<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Tests\Feature\Plans;

use App\Models\Server;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Mockery;
use MinePilot\Access\PermissionMap;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Enums\AiPermission;
use MinePilot\Enums\ChatMode;
use MinePilot\Enums\PowerAction;
use MinePilot\Models\EggMapping;
use MinePilot\Plans\ContentResolver;
use MinePilot\Plans\ConversationRef;
use MinePilot\Plans\Sleeper;
use MinePilot\Server\Contracts\ServerGateway;
use MinePilot\Tests\Fakes\FakeServerGateway;

/** Builds a Minecraft server, a user with chosen permissions and the fakes, all bound into the container. */
final class PlansFixture
{
    private static int $nextUserId = 100;

    public FakeServerGateway $gateway;
    public FakeSleeper $sleeper;
    public FakeContentResolver $resolver;
    public Server $server;
    public User $user;

    public static function make(): self
    {
        config(['cache.default' => 'array']);
        Cache::flush();

        $self = new self();
        $self->gateway = new FakeServerGateway();
        $self->sleeper = new FakeSleeper();
        $self->resolver = new FakeContentResolver();
        app()->instance(ServerGateway::class, $self->gateway);
        app()->instance(Sleeper::class, $self->sleeper);
        app()->instance(ContentResolver::class, $self->resolver);
        $self->server = self::server();
        $self->user = self::user(self::everything());

        return $self;
    }

    public static function server(): Server
    {
        $server = Server::factory()->create();
        EggMapping::factory()->create(['egg_id' => $server->egg_id, 'enabled' => true]);

        return $server;
    }

    /** @param list<string> $granted */
    public static function user(array $granted): User
    {
        $user = Mockery::mock(User::class)->makePartial();
        $user->forceFill(['id' => self::$nextUserId++]);
        // Never saved: without this, role checks (isRootAdmin) try to load the relation on a mock and crash.
        $user->setRelation('roles', new Collection());
        $user->shouldReceive('can')->andReturnUsing(static fn (mixed $key): bool => in_array($key, $granted, true));

        return $user;
    }

    /** @return list<string> */
    public static function everything(): array
    {
        $map = new PermissionMap();
        $keys = $map->nativeForExtract();
        foreach (AiPermission::cases() as $permission) {
            $keys = [...$keys, $map->customKey($permission), ...$map->native($permission)];
        }
        foreach (PowerAction::cases() as $action) {
            $keys = [...$keys, ...$map->nativeForPower($action)];
        }

        return $keys;
    }

    /** @return list<string> everything except the AI permission $without */
    public static function everythingWithout(AiPermission $without): array
    {
        return array_values(array_diff(self::everything(), [(new PermissionMap())->customKey($without)]));
    }

    public function state(?User $user = null, ?Server $server = null, ChatMode $mode = ChatMode::Agent): ConversationState
    {
        return app(ConversationStore::class)->update(
            ($user ?? $this->user)->id,
            ($server ?? $this->server)->id,
            static fn (ConversationState $s) => $s->mode = $mode,
        );
    }

    public function ref(?User $user = null, ?Server $server = null): ConversationRef
    {
        return ConversationRef::of(app(ConversationStore::class)->get(($user ?? $this->user)->id, ($server ?? $this->server)->id));
    }

    /** @return array<string, mixed> */
    public static function proposal(array $steps, string $title = 'Test plan'): array
    {
        return ['title' => $title, 'steps' => $steps];
    }

    /** @return array<string, mixed> */
    public static function step(string $type, array $params, string $reason = 'because'): array
    {
        return ['type' => $type, 'params' => $params, 'reason' => $reason];
    }
}
