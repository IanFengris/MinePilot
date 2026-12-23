<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

use MinePilot\Security\RedactionRules;
use MinePilot\Security\SecretRedactor;

function redactor(): SecretRedactor
{
    return new SecretRedactor(new RedactionRules());
}

test('test_redacts_secret_keys_in_properties_files', function () {
    $out = redactor()->redactFile('server.properties', "motd=Hello\nrcon.password=hunter2\nmanagement-server-secret = abc\nmax-players=20\n");

    expect($out)->toContain('rcon.password=«redacted:rcon.password»')
        ->toContain('management-server-secret = «redacted:management-server-secret»')
        ->toContain('motd=Hello')->toContain('max-players=20')->not->toContain('hunter2');
});

test('test_redacts_secret_keys_in_yaml_files', function () {
    $yaml = "database:\n  password: s3cret # comment\n  host: localhost\nlist:\n  - token: abc123\n'api-key': \"k\"\n";

    $out = redactor()->redactFile('config.yml', $yaml);

    expect($out)->toContain('password: «redacted:password»')->toContain('- token: «redacted:token»')
        ->toContain("'api-key': «redacted:api-key»")->toContain('host: localhost')->toContain('database:')
        ->not->toContain('s3cret')->not->toContain('abc123');
});

test('test_redacts_secret_keys_in_toml_files_including_velocity_forwarding', function () {
    $out = redactor()->redactFile('velocity.toml', "motd = \"Hi\"\nforwarding-secret-file = \"forwarding.secret\"\nplayer-info-forwarding-mode = \"modern\"\n");

    expect($out)->toContain('forwarding-secret-file = "forwarding.secret"')->toContain('motd = "Hi"');
});

test('test_redacts_secret_keys_in_json_files', function () {
    $json = '{"name": "x", "apiKey": "abc-def", "nested": {"token": 12345, "ok": true}, "password": {"a": 1}}';

    $out = redactor()->redactFile('settings.json', $json);

    expect($out)->toContain('"apiKey": "«redacted:apiKey»"')->toContain('"token": "«redacted:token»"')
        ->toContain('"name": "x"')->toContain('"ok": true')->not->toContain('abc-def')->not->toContain('12345');
    expect(json_decode($out, true))->toBeArray();
});

test('test_redacts_secret_keys_in_conf_files', function () {
    expect(redactor()->redactFile('app.conf', "user=a\nsecret: xyz\n"))->toContain('secret: «redacted:secret»')->not->toContain('xyz');
});

test('test_ignores_comment_sentences_and_non_secret_keys', function () {
    $text = "# Set the password: it must be long\nmotd=Hi\nbypass-worlds=world\n";

    expect(redactor()->redactFile('server.properties', $text))->toBe($text);
});

test('test_keeps_crlf_line_endings_intact', function () {
    $out = redactor()->redactFile('a.properties', "a=1\r\npassword=x\r\nb=2\r\n");

    expect($out)->toBe("a=1\r\npassword=«redacted:password»\r\nb=2\r\n");
});

test('test_redacts_free_text_secrets_in_any_file', function () {
    $sk = 'sk-'.str_repeat('A', 24);
    $gh = 'ghp_'.str_repeat('b', 36);
    $jwt = 'eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIn0.abc_DEF-123';

    $out = redactor()->redactFile('notes.txt', "key $sk and $gh and $jwt end");

    expect($out)->toBe('key «redacted:api_key» and «redacted:github_token» and «redacted:jwt» end');
});

test('test_free_text_pattern_does_not_fire_inside_ordinary_words', function () {
    $text = 'task-'.str_repeat('a', 30);

    expect(redactor()->redactText($text))->toBe($text);
});

test('test_forwarding_secret_file_is_fully_redacted', function () {
    $out = redactor()->redactFile('some/dir/Forwarding.Secret', "line1\nline2");

    expect($out)->toBe('«redacted:Forwarding.Secret»')->not->toContain('line1');
});

test('test_redaction_is_idempotent', function () {
    $once = redactor()->redactFile('server.properties', "rcon.password=hunter2\n");

    expect(redactor()->redactFile('server.properties', $once))->toBe($once);
});

test('test_redact_text_does_not_apply_config_key_rules', function () {
    expect(redactor()->redactText('password=hunter2'))->toBe('password=hunter2');
});

test('test_contains_placeholder_detects_redacted_values', function () {
    expect(redactor()->containsPlaceholder('a=«redacted:password»'))->toBeTrue()
        ->and(redactor()->containsPlaceholder('a=b'))->toBeFalse();
});

test('test_redacts_secrets_on_diff_lines_of_every_format', function (string $path, string $line) {
    foreach (['+', '-', ' '] as $marker) {
        foreach (['', '  '] as $indent) {
            expect(redactor()->redactFile($path, $marker.$indent.$line))->toContain('«redacted:')->not->toContain('hunter2');
        }
    }
})->with([
    ['a.properties', 'rcon.password=hunter2'],
    ['a.yml', 'password: hunter2'],
    ['a.yml', '- token: hunter2'],
    ['a.toml', 'secret = "hunter2"'],
    ['a.json', '"token": "hunter2"'],
]);

test('test_backup_copies_and_env_files_are_redacted_like_the_original', function (string $path) {
    expect(redactor()->redactFile($path, "password=hunter2\n"))->not->toContain('hunter2');
})->with([
    '.env', '.env.local', 'config.ini', 'server.properties.bak', 'server.properties~', 'server.properties.old.2',
    'server.properties.2024-01-01', 'server.properties.txt', 'server.properties.bak.txt', 'server.properties.disabled', 'forwarding.secret.bak',
]);

test('test_a_regex_failure_hides_the_text_instead_of_emptying_it', function () {
    $limit = (string) ini_get('pcre.backtrack_limit');
    $jit = (string) ini_get('pcre.jit');
    ini_set('pcre.jit', '0');
    ini_set('pcre.backtrack_limit', '1');
    try {
        $out = redactor()->redactFile('a.properties', str_repeat('k', 200)."=v\n");
    } finally {
        ini_set('pcre.backtrack_limit', $limit);
        ini_set('pcre.jit', $jit);
    }

    expect($out)->toBe('«redacted:redaction-failed»');
});

test('test_secrets_are_found_wherever_a_config_can_hold_them', function (string $file, string $text) {
    $out = redactor()->redactFile($file, $text);

    expect($out)->not->toContain('HUNTER')->toContain('«redacted:')
        ->and(redactor()->redactFile($file, $out))->toBe($out);
})->with([
    'commented properties' => ['server.properties', '#rcon.password=HUNTER'],
    'value starting with #' => ['server.properties', 'rcon.password=#HUNTER'],
    'commented yaml' => ['c.yml', '  # password: HUNTER'],
    'commented toml' => ['c.toml', '# password = "HUNTER"'],
    'yaml literal' => ['c.yml', "password: |\n  HUNTER: x\n  HUNTER\nport: 1"],
    'yaml folded' => ['c.yml', "a:\n  password: >-\n    HUNTER"],
    'yaml next line' => ['c.yml', "password:\n  HUNTER"],
    'yaml list' => ['c.yml', "tokens:\n  - HUNTER\n  - \"HUNTER\"\r\n"],
    'yaml list at key level' => ['c.yml', "tokens:\n- HUNTER"],
    'yaml list in a diff' => ['c.yml', "--- a/c.yml\n+++ b/c.yml\n@@ -1 +1 @@\n tokens:\n-  - HUNTER\n+  - HUNTER2\n"],
    'yaml inline map' => ['c.yml', 'mysql: {user: a, password: HUNTER}'],
    'yaml inline list' => ['c.yml', 'x: {tokens: [HUNTER, HUNTER]}'],
    'url password' => ['c.yml', 'url: jdbc:mysql://root:HUN@HUNTER@db/x'],
    'url parameter' => ['c.yml', 'url: jdbc:mysql://db/x?user=a&password=HUNTER&ssl=1'],
    'webhook' => ['c.yml', 'hook: https://discord.com/api/webhooks/123/HUNTER'],
    'pwd' => ['c.yml', 'pwd: HUNTER'],
    'private key' => ['c.yml', 'private-key: HUNTER'],
    'toml inline' => ['c.toml', 'db = { user = "a", password = "HUNTER" }'],
    'toml multi-line string' => ['c.toml', "password = \"\"\"\nHUNTER\n\"\"\""],
    'toml multi-line list' => ['c.toml', "tokens = [\n  \"HUNTER\",\n  \"HUNTER\",\n]"],
    'json list' => ['c.json', '{"tokens": ["HUNTER", "a]HUNTER"]}'],
    'json comment' => ['c.json', '// "password": "HUNTER"'],
    'json5' => ['c.json5', '{password: "HUNTER"}'],
    'conf block' => ['c.conf', 'db { password = "HUNTER" }'],
    'hocon' => ['c.hocon', 'password = "HUNTER"'],
    'xml' => ['c.xml', '<password>HUNTER</password>'],
    'xml attribute' => ['c.xml', '<db user="a" password="HUNTER"/>'],
    'txt' => ['c.txt', 'password=HUNTER'],
    'skript' => ['c.sk', 'password: HUNTER'],
    'named yaml entries' => ['c.yml', "tokens:\n  discord: HUNTER\n  password:\n    HUNTER\n  slack: HUNTER # x\n  deep:\n    er:\n      - name: HUNTER\n  text: |\n    HUNTER: 1\n  # old: HUNTER\n  # - HUNTER\n"],
    'named yaml entries in a diff' => ['c.yml', "--- a/c.yml\n+++ b/c.yml\n@@ -1 +1 @@\n tokens:\n-  discord: HUNTER\n+  discord: HUNTER2\n"],
    'nested yaml flow map' => ['c.yml', "x: {tokens: {discord: HUNTER, more: {a: HUNTER}}}\n"],
    'yaml flow map over lines' => ['c.yml', "tokens: {\n  discord: HUNTER,\n  b: HUNTER }\n"],
    'named json entries' => ['c.json', '{"db": {"tokens": {"discord": "HUNTER", "x": [{"y": "HUNTER"}], "brace": "}HUNTER"}}, "z": 1}'],
    'cut json group' => ['c.json', '{"tokens": {"discord": "HUNTER",'],
    'toml section' => ['c.toml', "[tokens]\ndiscord = \"HUNTER\"\nmore = [\"HUNTER\"]\n\n[tokens.sub]\na = \"HUNTER\"\n"],
    'ini section' => ['c.ini', "[Passwords]\nadmin=HUNTER\n;old=HUNTER\n"],
    'hocon group' => ['c.conf', "tokens {\n  discord = \"HUNTER\"\n}\n"],
    'nested xml' => ['c.xml', '<cfg><tokens a="1"><discord>HUNTER</discord><b><c>HUNTER</c></b></tokens><port>1</port></cfg>'],
    'bearer' => ['latest.log', 'Authorization: Bearer HUNTERHUNTERHUNTER'],
]);

test('test_ordinary_config_text_stays_as_it_is', function (string $file, string $text) {
    expect(redactor()->redactFile($file, $text))->toBe($text);
})->with([
    ['c.yml', "bypass:\n  - world\ncompass:\n  - spawn\nurl: https://example.com:8080/a?page=2\n# The token: ask an admin for it\nlist:\n  - a: b\n"],
    ['c.yml', "tokens:\n  # one per line\n  enabled: true\n  extra: []\nafter:\n  - x\n  y: z\n"],
    ['c.sk', "if {password::%player%} is set:\n    stop\n"],
    ['c.json', '{"motd": "hi", "list": ["a", "b"], "port": 25565}'],
]);

test('test_what_follows_a_secret_group_stays_readable', function (string $file, string $text, string $rest) {
    expect(redactor()->redactFile($file, $text))->not->toContain('HUNTER')->toEndWith($rest);
})->with([
    ['c.yml', "tokens:\n  discord: HUNTER\nport: 25565\n", "port: 25565\n"],
    ['c.json', '{"tokens": {"discord": "HUNTER"}, "port": 1}', ', "port": 1}'],
    ['c.toml', "[tokens]\ndiscord = \"HUNTER\"\n\n[server]\nport = 1\n", "\n\n[server]\nport = 1\n"],
    ['c.conf', "tokens {\n discord = HUNTER\n}\nport = 1\n", "\nport = 1\n"],
    ['c.xml', '<a><tokens><b>HUNTER</b></tokens><port>1</port></a>', '</tokens><port>1</port></a>'],
]);

test('test_redacted_json_stays_valid', function () {
    $out = redactor()->redactFile('c.json', '{"tokens": ["a", "b"], "db": {"password": "x", "port": 1}}');

    expect(json_decode($out, true))->toBe(['tokens' => '«redacted:tokens»', 'db' => ['password' => '«redacted:password»', 'port' => 1]]);
});

test('test_empty_and_on_off_values_stay_so_the_file_can_be_written_back', function (string $file, string $text) {
    expect(redactor()->redactFile($file, $text))->toBe($text);
})->with([
    ['paper-global.yml', "velocity:\n  secret: ''\n  require-password: true\n  token: \"\" # none\n"],
    ['a.json', '{"use-token": true, "token": null, "password": ""}'],
    ['velocity.toml', "use_token = false\nforwarding-secret-file = \"forwarding.secret\"\n"],
]);

test('test_numeric_and_short_passwords_are_still_redacted', function () {
    expect(redactor()->redactFile('a.yml', "password: 1234\npin-password: 'x'\n"))->not->toContain('1234')->not->toContain("'x'");
});

test('test_secrets_in_key_files_scripts_and_old_forge_configs_are_hidden', function (string $file, string $text) {
    expect(redactor()->redactFile($file, $text))->not->toContain('hunter2');
})->with([
    ['plugins/floodgate/key.pem', 'hunter2'],
    ['plugins/Votifier/rsa/private.key', 'hunter2'],
    ['notes.md', "-----BEGIN RSA PRIVATE KEY-----\nhunter2\n-----END RSA PRIVATE KEY-----"],
    ['config/mod.cfg', "general {\n    S:password=hunter2\n}"],
    ['config/mod.cfg', "S:\"Bot Token\"=hunter2\n"],
    ['config.yml.new', "password: hunter2\n"],
    ['config.yml_bak', "password: hunter2\n"],
    ['.env-prod', "DB_PASSWORD=hunter2\n"],
    ['docker.yml', "environment:\n  - RCON_PASSWORD=hunter2\n"],
    ['start.sh', "export DB_PASSWORD=hunter2\njava -Dpassword=hunter2 -jar server.jar\n"],
    ['a.yml', "license-key: hunter2\n"],
    ['docker.yml', "environment:\n  - \"RCON_PASSWORD=my hunter2 word\"\n  - TOKEN='abc hunter2'\n"],
    ['start.ps1', "\$password = \"hunter2\"\n\$env:RCON_PASSWORD=\"hunter2\"\n"],
]);

test('test_a_long_list_value_does_not_hide_the_whole_file', function () {
    expect(redactor()->redactFile('a.yml', '- motd='.str_repeat(' ', 5000)."x\n"))->toEndWith("x\n");
});

test('test_forge_type_prefixes_do_not_hide_ordinary_settings', function () {
    $text = "general {\n    B:enabled=true\n    S:motd=Hello\n}\n";

    expect(redactor()->redactFile('config/mod.cfg', $text))->toBe($text);
});
