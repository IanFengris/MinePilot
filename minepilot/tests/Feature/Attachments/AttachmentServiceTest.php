<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use App\Models\Server;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use MinePilot\Access\PermissionMap;
use MinePilot\Ai\Dto\ModelInfo;
use MinePilot\Attachments\AttachmentKind;
use MinePilot\Attachments\AttachmentService;
use MinePilot\Attachments\Exceptions\InvalidAttachment;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\AiPermission;
use MinePilot\Enums\MessageRole;
use MinePilot\Enums\ModelTier;
use MinePilot\Enums\PowerAction;
use MinePilot\Exceptions\AccessDenied;
use MinePilot\Exceptions\PathNotAllowed;
use MinePilot\Models\EggMapping;
use MinePilot\Server\Contracts\ServerGateway;
use MinePilot\Tests\Fakes\FakeServerGateway;

const ATT_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

/** @param list<string> $granted */
function attUser(int $id, array $granted): User
{
    $user = Mockery::mock(User::class)->makePartial();
    $user->setAttribute('id', $id);
    $user->shouldReceive('can')->andReturnUsing(static fn (mixed $ability): bool => in_array($ability, $granted, true));

    return $user;
}

/** @return list<string> */
function attEverything(): array
{
    $map = new PermissionMap();
    $keys = [];
    foreach (AiPermission::cases() as $permission) {
        $keys = [...$keys, $map->customKey($permission), ...$map->native($permission)];
    }
    foreach (PowerAction::cases() as $action) {
        $keys = [...$keys, ...$map->nativeForPower($action)];
    }

    return $keys;
}

function attServer(): Server
{
    $server = Server::factory()->create();
    EggMapping::factory()->create(['egg_id' => $server->egg_id, 'enabled' => true]);

    return $server;
}

function attService(?FakeServerGateway $gateway = null): AttachmentService
{
    app()->instance(ServerGateway::class, $gateway ?? new FakeServerGateway());

    return app(AttachmentService::class);
}

function attFile(string $name, string $content): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $content);
}

function attModel(bool $images): ModelInfo
{
    return new ModelInfo('m', 'M', ModelTier::Standard, 100000, $images, true);
}

beforeEach(fn () => Storage::fake('local'));

test('test_stores_a_text_upload_under_user_and_server', function () {
    $user = attUser(7, attEverything());
    $server = attServer();

    $attachment = attService()->store($user, $server, attFile('latest.log', "line\n"));

    expect($attachment->kind)->toBe(AttachmentKind::Text)->and($attachment->name)->toBe('latest.log')->and($attachment->size)->toBe(5);
    Storage::disk('local')->assertExists("minepilot/attachments/7/{$server->id}/{$attachment->id}");
});

test('test_refuses_unsupported_types_and_disguised_content', function (string $name, string $content, string $reason) {
    try {
        attService()->store(attUser(7, attEverything()), attServer(), attFile($name, $content));
        $this->fail('expected exception');
    } catch (InvalidAttachment $e) {
        expect($e->reason)->toBe($reason);
    }
})->with([
    'exe' => ['tool.exe', 'MZ', InvalidAttachment::UNSUPPORTED_TYPE],
    'jar' => ['plugin.jar', 'PK', InvalidAttachment::UNSUPPORTED_TYPE],
    'text with NUL' => ['a.txt', "bin\0ary", InvalidAttachment::MIME_MISMATCH],
    'png that is text' => ['a.png', 'just text', InvalidAttachment::MIME_MISMATCH],
    'zip that is text' => ['a.zip', 'just text', InvalidAttachment::MIME_MISMATCH],
]);

test('test_refuses_files_over_the_size_limit', function () {
    config()->set('minepilot.max_attachment_bytes', 10);

    try {
        attService()->store(attUser(7, attEverything()), attServer(), attFile('a.txt', str_repeat('x', 11)));
        $this->fail('expected exception');
    } catch (InvalidAttachment $e) {
        expect($e->reason)->toBe(InvalidAttachment::TOO_LARGE);
    }

    expect(attService()->store(attUser(7, attEverything()), attServer(), attFile('b.txt', str_repeat('x', 10)))->size)->toBe(10);
});

test('test_refuses_too_many_stored_attachments_and_too_many_ids', function () {
    config()->set('minepilot.max_attachments_per_message', 1);
    $user = attUser(7, attEverything());
    $server = attServer();
    $service = attService();
    $ids = [];

    for ($i = 0; $i < 5; $i++) {
        $ids[] = $service->store($user, $server, attFile("f{$i}.txt", 'hello'))->id;
    }

    expect(fn () => $service->store($user, $server, attFile('over.txt', 'hello')))->toThrow(InvalidAttachment::class)
        ->and(fn () => $service->forMessage($user, $server, array_slice($ids, 0, 2)))->toThrow(InvalidAttachment::class);
});

test('test_accepts_a_real_png_and_a_zip', function () {
    $user = attUser(7, attEverything());
    $server = attServer();
    $zipPath = tempnam(sys_get_temp_dir(), 'mpzip');
    $zip = new ZipArchive();
    $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('a.txt', 'x');
    $zip->close();

    $png = attService()->store($user, $server, attFile('shot.png', (string) base64_decode(ATT_PNG)));
    $archive = attService()->store($user, $server, attFile('world.zip', (string) file_get_contents($zipPath)));

    expect($png->kind)->toBe(AttachmentKind::Image)->and($png->mime)->toBe('image/png')
        ->and($archive->kind)->toBe(AttachmentKind::Zip)
        ->and(attService()->forMessage($user, $server, [$archive->id], null)[0]->text)->toContain('a.txt (1 B)');
});

test('test_another_users_attachment_id_is_unusable', function () {
    $owner = attUser(7, attEverything());
    $other = attUser(8, attEverything());
    $server = attServer();
    $service = attService();
    $id = $service->store($owner, $server, attFile('a.txt', 'secret notes'))->id;

    expect(fn () => $service->forMessage($other, $server, [$id]))->toThrow(InvalidAttachment::class)
        ->and(fn () => $service->forMessage($owner, attServer(), [$id]))->toThrow(InvalidAttachment::class)
        ->and(fn () => $service->forMessage($owner, $server, ['../../7/1/x']))->toThrow(InvalidAttachment::class)
        ->and($service->forMessage($owner, $server, [$id]))->toHaveCount(1);
});

test('test_text_is_redacted_for_the_model_and_in_the_preview', function () {
    $user = attUser(7, attEverything());
    $server = attServer();
    $service = attService();
    $id = $service->store($user, $server, attFile('server.properties', "motd=Hi\nrcon.password=hunter2\n"))->id;

    $content = $service->forMessage($user, $server, [$id])[0];

    $state = ConversationState::create(7, $server->id, now()->toImmutable());
    $state->messages[] = new StoredMessage('m1', MessageRole::User, 'look', now()->toImmutable(), attachmentIds: [$id]);
    $preview = $service->previewShared($state);

    expect($content->text)->toContain('motd=Hi')->toContain('«redacted:rcon.password»')->not->toContain('hunter2')
        ->and($preview)->toHaveCount(1)
        ->and($preview[0]['name'])->toBe('server.properties')
        ->and($preview[0]['text'])->toBe($content->text);
});

test('test_long_text_is_truncated_after_redaction', function () {
    config()->set('minepilot.attachment_text_max_bytes', 20);
    $user = attUser(7, attEverything());
    $server = attServer();
    $service = attService();
    $id = $service->store($user, $server, attFile('a.txt', str_repeat('abcdefghij', 10)))->id;

    $text = (string) $service->forMessage($user, $server, [$id])[0]->text;

    expect($text)->toStartWith(str_repeat('abcdefghij', 2))->toContain('truncated')->not->toContain(str_repeat('abcdefghij', 3));

    $log = $service->store($user, $server, attFile('b.log', str_repeat('old line ', 10).'the crash'))->id;
    expect((string) $service->forMessage($user, $server, [$log])[0]->text)->toEndWith('the crash');
});

test('test_a_small_model_gets_less_text_but_still_the_end_of_a_log', function () {
    $user = attUser(7, attEverything());
    $server = attServer();
    $service = attService();
    $id = $service->store($user, $server, attFile('latest.log', str_repeat("old line\n", 10000).'the crash'))->id;
    $small = new ModelInfo('s', 's', ModelTier::Standard, 8000, false, true);

    $text = (string) $service->forMessage($user, $server, [$id], $small)[0]->text;

    expect($text)->toEndWith('the crash')->and(strlen($text))->toBeLessThan(8200);
});

test('test_images_are_sent_only_when_the_model_supports_images', function () {
    $user = attUser(7, attEverything());
    $server = attServer();
    $service = attService();
    $id = $service->store($user, $server, attFile('shot.png', (string) base64_decode(ATT_PNG)))->id;

    $skipped = $service->forMessage($user, $server, [$id], attModel(false))[0];
    $sent = $service->forMessage($user, $server, [$id], attModel(true))[0];

    expect($skipped->skipped)->toBeTrue()->and($skipped->image)->toBeNull()->and($skipped->note)->not->toBeEmpty()
        ->and($sent->skipped)->toBeFalse()->and($sent->image?->mimeType)->toBe('image/png')
        ->and($sent->image?->base64Data)->toBe(ATT_PNG);
});

test('test_attach_server_file_needs_read_permission', function () {
    $gateway = new FakeServerGateway();
    $gateway->files['server.properties'] = "motd=Hi\n";
    $server = attServer();

    expect(fn () => attService($gateway)->attachServerFile(attUser(7, []), $server, 'server.properties'))
        ->toThrow(AccessDenied::class);
});

test('test_attach_server_file_refuses_denied_paths_and_non_text', function () {
    $gateway = new FakeServerGateway();
    $gateway->files['.pelican/secret.txt'] = 'x';
    $gateway->files['plugins/a.jar'] = 'PK';
    $user = attUser(7, attEverything());
    $server = attServer();

    expect(fn () => attService($gateway)->attachServerFile($user, $server, '.pelican/secret.txt'))->toThrow(PathNotAllowed::class)
        ->and(fn () => attService($gateway)->attachServerFile($user, $server, 'plugins/a.jar'))->toThrow(InvalidAttachment::class)
        ->and(fn () => attService($gateway)->attachServerFile($user, $server, '../etc/a.txt'))->toThrow(PathNotAllowed::class);
});

test('test_attach_server_file_adds_a_read_grant_and_redacts_by_server_path', function () {
    $gateway = new FakeServerGateway();
    $gateway->files['config/a.yml'] = "password: hunter2\nname: x\n";
    $user = attUser(7, attEverything());
    $server = attServer();
    app()->instance(ServerGateway::class, $gateway);
    app(ConversationStore::class)->getOrCreate(7, $server->id);

    $attachment = attService($gateway)->attachServerFile($user, $server, 'config/a.yml');

    $state = app(ConversationStore::class)->get(7, $server->id);
    $content = attService($gateway)->forMessage($user, $server, [$attachment->id])[0];

    expect($state?->hasReadGrant('config/a.yml'))->toBeTrue()
        ->and($state?->hasReadGrant('config/other.yml'))->toBeFalse()
        ->and($content->text)->not->toContain('hunter2')->toContain('name: x');
});

test('test_attach_server_file_does_not_create_a_conversation', function () {
    $gateway = new FakeServerGateway();
    $gateway->files['a.txt'] = 'x';
    $server = attServer();

    attService($gateway)->attachServerFile(attUser(7, attEverything()), $server, 'a.txt');

    expect(app(ConversationStore::class)->get(7, $server->id))->toBeNull();
});

test('test_delete_for_conversation_removes_all_attachments', function () {
    $user = attUser(7, attEverything());
    $server = attServer();
    $service = attService();
    $id = $service->store($user, $server, attFile('a.txt', 'hello'))->id;

    $service->deleteForConversation(7, $server->id);

    expect(fn () => $service->forMessage($user, $server, [$id]))->toThrow(InvalidAttachment::class);
    Storage::disk('local')->assertMissing("minepilot/attachments/7/{$server->id}/{$id}");
});

test('test_an_attachment_that_cannot_be_written_is_refused', function () {
    $server = attServer();
    $disk = Mockery::mock(Storage::fake('local'))->makePartial();
    $disk->shouldReceive('put')->andReturnFalse();
    Storage::set('local', $disk);

    expect(fn () => app(AttachmentService::class)->store(attUser(7, attEverything()), $server, UploadedFile::fake()->createWithContent('a.txt', 'hello')))
        ->toThrow(InvalidAttachment::class);
});

test('test_all_attachments_together_stay_within_a_share_of_the_window', function () {
    $user = attUser(7, attEverything());
    $server = attServer();
    $service = attService();
    $model = new ModelInfo('s', 's', ModelTier::Standard, 8000, false, true);
    $ids = [$service->store($user, $server, attFile('small.txt', str_repeat('s', 1000)))->id];
    foreach (range(1, 4) as $i) {
        $ids[] = $service->store($user, $server, attFile("big$i.txt", str_repeat('b', 9000)))->id;
    }

    $sizes = array_map(static fn ($content): int => substr_count((string) $content->text, $content->name === 'small.txt' ? 's' : 'b'), $service->forMessage($user, $server, $ids, $model));

    expect($service->textLimit(7, $server->id, $ids, $model))->toBe(1750) // (8000 - 1000) / 4
        ->and($sizes[0])->toBe(1000)
        ->and($service->estimateTokens(7, $server->id, $ids))->toBe(9250);

    // The preview shows exactly what is sent, also when some are still waiting in the composer.
    $state = ConversationState::create(7, $server->id, CarbonImmutable::now());
    expect(array_column($service->previewShared($state, $model, $ids), 'text'))
        ->toBe(array_column($service->forMessage($user, $server, $ids, $model), 'text'));
});
