<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use MinePilot\Attachments\AttachmentPruner;
use MinePilot\Attachments\AttachmentService;
use MinePilot\Attachments\Exceptions\InvalidAttachment;
use MinePilot\Conversation\ConversationState;
use MinePilot\Conversation\ConversationStore;
use MinePilot\Conversation\StoredMessage;
use MinePilot\Enums\MessageRole;
use MinePilot\Jobs\PruneAttachmentsJob;
use MinePilot\Providers\RouteServiceProvider;
use MinePilot\Server\Contracts\ServerGateway;
use MinePilot\Tests\Feature\Plans\PlansFixture as F;

beforeEach(function () {
    Storage::fake('local');
    config(['cache.default' => 'array']);
    Illuminate\Support\Facades\Cache::flush();
});

function lifeFile(string $name = 'a.txt', string $content = 'hello'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $content);
}

test('test_prune_job_deletes_expired_attachments_and_frees_the_count_quota', function () {
    config(['minepilot.max_attachments_per_message' => 1]);
    $f = F::make();
    $service = app(AttachmentService::class);
    for ($i = 0; $i < 5; $i++) {
        $service->store($f->user, $f->server, lifeFile("f{$i}.txt"));
    }
    expect(fn () => $service->store($f->user, $f->server, lifeFile('over.txt')))->toThrow(InvalidAttachment::class);

    $this->travel(config('minepilot.attachment_ttl_minutes') + 1)->minutes();
    (new PruneAttachmentsJob())->handle(app(AttachmentPruner::class));

    expect(Storage::disk('local')->allFiles('minepilot/attachments'))->toBe([])
        ->and($service->store($f->user, $f->server, lifeFile('again.txt'))->name)->toBe('again.txt');
});

test('test_prune_keeps_fresh_attachments_and_those_a_live_conversation_still_sends', function () {
    $f = F::make();
    $service = app(AttachmentService::class);
    $old = $service->store($f->user, $f->server, lifeFile('old.txt'));
    $this->travel(config('minepilot.attachment_ttl_minutes') + 1)->minutes();
    $fresh = $service->store($f->user, $f->server, lifeFile('fresh.txt'));
    // travel() moves the clock, not file times: give the fresh upload the travelled time.
    foreach (['', '.json'] as $suffix) {
        touch(Storage::disk('local')->path("minepilot/attachments/{$f->user->id}/{$f->server->id}/{$fresh->id}{$suffix}"), now()->getTimestamp());
    }
    app(ConversationStore::class)->update($f->user->id, $f->server->id, function (ConversationState $s) use ($old): void {
        $s->messages[] = new StoredMessage('m', MessageRole::User, 'see file', CarbonImmutable::now(), attachmentIds: [$old->id]);
    });

    app(AttachmentPruner::class)->pruneAll();

    $dir = "minepilot/attachments/{$f->user->id}/{$f->server->id}";
    Storage::disk('local')->assertExists("{$dir}/{$old->id}");
    Storage::disk('local')->assertExists("{$dir}/{$fresh->id}");
});

test('test_prune_removes_old_attachments_once_the_conversation_is_gone', function () {
    $f = F::make();
    $old = app(AttachmentService::class)->store($f->user, $f->server, lifeFile('old.txt'));
    $this->travel(config('minepilot.attachment_ttl_minutes') + 1)->minutes();

    $deleted = app(AttachmentPruner::class)->pruneAll();

    expect($deleted)->toBe(1);
    Storage::disk('local')->assertMissing("minepilot/attachments/{$f->user->id}/{$f->server->id}/{$old->id}");
});

test('test_the_per_user_byte_quota_is_enforced_across_servers_and_freed_by_deleting', function () {
    config(['minepilot.max_attachment_total_bytes' => 10]);
    $f = F::make();
    $second = F::server();
    $service = app(AttachmentService::class);
    $service->store($f->user, $f->server, lifeFile('a.txt', '123456'));

    try {
        $service->store($f->user, $second, lifeFile('b.txt', '12345'));
        $this->fail('expected exception');
    } catch (InvalidAttachment $e) {
        expect($e->reason)->toBe(InvalidAttachment::QUOTA_EXCEEDED);
    }

    $service->deleteForConversation($f->user->id, $f->server->id);
    expect($service->store($f->user, $second, lifeFile('b.txt', '12345'))->size)->toBe(5);
});

test('test_a_server_file_attachment_is_stored_redacted_and_follows_the_same_ttl', function () {
    $f = F::make();
    $f->gateway->put('server.properties', "motd=Hi\nrcon.password=hunter2\n");
    app()->instance(ServerGateway::class, $f->gateway);

    $attachment = app(AttachmentService::class)->attachServerFile($f->user, $f->server, 'server.properties');

    $stored = Storage::disk('local')->get("minepilot/attachments/{$f->user->id}/{$f->server->id}/{$attachment->id}");
    $plain = Crypt::decryptString($stored);
    expect($stored)->not->toContain('motd=Hi') // encrypted on disk
        ->and($plain)->toContain('motd=Hi')->not->toContain('hunter2')
        ->and(Storage::disk('local')->get("minepilot/attachments/{$f->user->id}/{$f->server->id}/{$attachment->id}.json"))->not->toContain('server.properties');
    $this->travel(config('minepilot.attachment_ttl_minutes') + 1)->minutes();
    app(AttachmentPruner::class)->pruneAll();
    expect(Storage::disk('local')->allFiles('minepilot/attachments'))->toBe([]);
});

test('test_one_attachment_can_be_removed_only_from_the_own_directory', function () {
    $f = F::make();
    $service = app(AttachmentService::class);
    $attachment = $service->store($f->user, $f->server, lifeFile());
    $path = "minepilot/attachments/{$f->user->id}/{$f->server->id}/{$attachment->id}";

    $service->remove(F::user(F::everything()), $f->server, $attachment->id);
    Storage::disk('local')->assertExists($path);
    $service->remove($f->user, $f->server, $attachment->id);
    Storage::disk('local')->assertMissing($path);
});

test('test_the_upload_route_carries_the_throttle_middleware_named_in_config', function () {
    app()->register(RouteServiceProvider::class);

    $route = Route::getRoutes()->getByName('minepilot.attachments.store');

    expect($route->gatherMiddleware())->toContain(config('minepilot.attachment_upload_throttle'));
});
