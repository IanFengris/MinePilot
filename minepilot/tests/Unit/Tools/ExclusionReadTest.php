<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Tests\Fakes\FakeServerGateway;
use MinePilot\Tests\Unit\Tools\ToolFixtures;
use MinePilot\Tools\Server\ReadFileTool;

function exclusionReadTool(ToolFixtures $f): ReadFileTool
{
    return new ReadFileTool($f->support, $f->gateway, $f->reads, $f->redactor);
}

test('test_an_excluded_path_is_refused_even_with_a_read_grant', function () {
    $f = new ToolFixtures((new FakeServerGateway())->put('plugins/EssentialsX/config.yml', 'secret-ish: 1')->put('plugins/Other/a.yml', 'ok: 1'));
    $context = $f->context(['plugins']);
    $context->state->exclusions = ['plugins/EssentialsX'];

    $blocked = exclusionReadTool($f)->run($context, ['path' => 'plugins/EssentialsX/config.yml']);
    $allowed = exclusionReadTool($f)->run($context, ['path' => 'plugins/Other/a.yml']);

    expect($blocked->isError)->toBeTrue()
        ->and($blocked->forAi)->toContain('excluded')->not->toContain('secret-ish')
        ->and($allowed->isError)->toBeFalse()->and($allowed->forAi)->toContain('ok: 1');
});

test('test_an_excluded_path_cannot_be_requested_for_reading', function () {
    $f = new ToolFixtures();
    $context = $f->context();
    $context->state->exclusions = ['world*'];

    expect($f->reads->readablePath($context, 'world_nether/level.dat'))->toBeNull()
        ->and($f->reads->readablePath($context, 'plugins/a.yml'))->toBe('plugins/a.yml');
});
