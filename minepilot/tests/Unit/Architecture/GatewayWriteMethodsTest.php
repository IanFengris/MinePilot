<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

/*
 * Security rule 1 (plan section 9): only the executor side may call write methods of ServerGateway.
 * A static check over the source tree, so a tool, a Livewire page or a service cannot start writing
 * to a server by accident. The list of write methods is read from the interface itself (everything below
 * the "---- write ----" marker), so a new write method is covered without touching this test.
 */

/** Source folders (relative to src/, with a trailing slash) and files that may call write methods. */
const GATEWAY_WRITE_ALLOWED = [
    'Server/',              // the gateway implementation itself
    'Plans/StepHandlers/',  // run only through StepRunner, called by PlanExecutor
    'Backups/',             // BackupService, FullBackupRunner, RollbackService, SnapshotRestorer
    'Plans/PlanExecutor.php',
];

/** @return list<string> */
function gatewayWriteMethods(string $root): array
{
    $interface = (string) file_get_contents($root . '/src/Server/Contracts/ServerGateway.php');
    $marker = strpos($interface, '---- write ----');
    expect($marker)->not->toBeFalse('ServerGateway lost its "---- write ----" marker');

    preg_match_all('/public function (\w+)\s*\(/', substr($interface, (int) $marker), $matches);

    return $matches[1];
}

/** @return array<string, string> relative path (forward slashes) => source without comments */
function sourceFilesOutsideAllowedList(string $root): array
{
    $files = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/src', FilesystemIterator::SKIP_DOTS));

    foreach ($iterator as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root . '/src/')));
        foreach (GATEWAY_WRITE_ALLOWED as $allowed) {
            if (str_starts_with($relative, $allowed)) {
                continue 2;
            }
        }
        $files[$relative] = (string) preg_replace('~/\*.*?\*/|(?<!:)//[^\n]*|^\s*\*[^\n]*~ms', '', (string) file_get_contents($file->getPathname()));
    }

    return $files;
}

test('test_security_rule_1_gateway_write_methods_are_called_only_by_the_executor_side', function () {
    $root = str_replace('\\', '/', dirname(__DIR__, 3));
    $methods = gatewayWriteMethods($root);
    expect($methods)->toContain('writeFile', 'deleteFiles', 'power', 'sendCommand', 'createBackup', 'restoreBackup');

    $violations = [];
    $pattern = '/(?:->|::)\s*(' . implode('|', array_map('preg_quote', $methods)) . ')\s*\(/';
    foreach (sourceFilesOutsideAllowedList($root) as $relative => $code) {
        if (preg_match_all($pattern, $code, $found, PREG_OFFSET_CAPTURE) > 0) {
            foreach ($found[1] as [$method, $offset]) {
                $violations[] = sprintf('src/%s:%d calls %s()', $relative, substr_count(substr($code, 0, $offset), "\n") + 1, $method);
            }
        }
    }

    expect($violations)->toBe([], "ServerGateway write methods called outside the allowed folders:\n" . implode("\n", $violations));
});

test('test_security_rule_1_gateway_is_only_implemented_inside_src_server', function () {
    $root = str_replace('\\', '/', dirname(__DIR__, 3));
    $implementations = [];

    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/src', FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root . '/src/')));
        if ($file->getExtension() === 'php' && ! str_starts_with($relative, 'Server/')
            && preg_match('/implements\s+[^{]*\bServerGateway\b/', (string) file_get_contents($file->getPathname())) === 1) {
            $implementations[] = $relative;
        }
    }

    expect($implementations)->toBe([]);
});
