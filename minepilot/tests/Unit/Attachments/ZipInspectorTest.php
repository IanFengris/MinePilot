<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Attachments\AttachmentTypes;
use MinePilot\Attachments\Exceptions\InvalidAttachment;
use MinePilot\Attachments\ZipInspector;

/**
 * @param array<string, string> $entries name => content
 */
function attMakeZip(array $entries): string
{
    $path = tempnam(sys_get_temp_dir(), 'mpzip');
    $zip = new ZipArchive();
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($entries as $name => $content) {
        $zip->addFromString($name, $content);
    }
    $zip->close();

    return $path;
}

function attInspector(): ZipInspector
{
    return new ZipInspector(new AttachmentTypes());
}

test('test_list_returns_names_and_sizes_only', function () {
    $path = attMakeZip(['config/a.yml' => 'abc', 'plugins/b.jar' => 'binary!!']);

    expect(attInspector()->list($path))->toBe([
        ['name' => 'config/a.yml', 'size' => 3],
        ['name' => 'plugins/b.jar', 'size' => 8],
    ]);
});

test('test_list_leaves_out_zip_slip_names', function () {
    $path = attMakeZip(['ok.txt' => 'x', '../evil.txt' => 'x', '/abs.txt' => 'x', 'a/../../b.txt' => 'x', 'C:/win.txt' => 'x']);

    expect(array_column(attInspector()->list($path), 'name'))->toBe(['ok.txt']);
});

test('test_read_entry_returns_text_and_never_extracts', function () {
    $path = attMakeZip(['dir/notes.txt' => 'hello']);
    $folder = $path.'-own'; // not the temp folder itself: other processes write there too
    mkdir($folder);
    rename($path, $folder.'/a.zip');

    expect(attInspector()->readEntry($folder.'/a.zip', 'dir/notes.txt'))->toBe('hello')
        ->and(scandir($folder))->toBe(['.', '..', 'a.zip'])
        ->and(file_exists(sys_get_temp_dir().'/dir/notes.txt'))->toBeFalse();
});

test('test_read_entry_rejects_zip_slip_and_absolute_names', function (string $entry) {
    $path = attMakeZip(['ok.txt' => 'x', '../evil.txt' => 'secret']);

    expect(fn () => attInspector()->readEntry($path, $entry))
        ->toThrow(InvalidAttachment::class);
})->with(['../evil.txt', 'a/../b.txt', '/etc/passwd.txt', 'C:/x.txt', "a\\b.txt", '']);

test('test_read_entry_rejects_non_text_entries', function () {
    $path = attMakeZip(['a.jar' => 'PK']);

    try {
        attInspector()->readEntry($path, 'a.jar');
        $this->fail('expected exception');
    } catch (InvalidAttachment $e) {
        expect($e->reason)->toBe(InvalidAttachment::ENTRY_NOT_TEXT);
    }
});

test('test_read_entry_enforces_the_size_cap', function () {
    $path = attMakeZip(['big.log' => str_repeat('a', 100)]);

    try {
        attInspector()->readEntry($path, 'big.log', 50);
        $this->fail('expected exception');
    } catch (InvalidAttachment $e) {
        expect($e->reason)->toBe(InvalidAttachment::TOO_LARGE);
    }
    expect(attInspector()->readEntry($path, 'big.log', 100))->toHaveLength(100);
});

test('test_not_a_zip_is_unreadable', function () {
    $path = tempnam(sys_get_temp_dir(), 'mpnozip');
    file_put_contents($path, 'not a zip');

    expect(fn () => attInspector()->list($path))->toThrow(InvalidAttachment::class);
});
